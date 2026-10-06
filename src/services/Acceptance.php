<?php

namespace justinholtweb\toss\services;

use Craft;
use craft\base\Component;
use craft\elements\User;
use craft\helpers\Db;
use craft\helpers\Json;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\AcceptanceRecord;
use justinholtweb\toss\records\VersionRecord;

/**
 * Who agreed to what, and when.
 *
 * This is the part of Toss that the plugin it is modelled on does not have, and the reason the
 * version table is append-only. An acceptance points at a **version id**, never at a policy: a
 * policy changes, and what somebody agreed to does not. Repointing an acceptance at the current
 * version — which is what storing a policy id would amount to — would quietly rewrite the past
 * every time an editor fixed a typo.
 *
 * Two questions have to be answerable years later:
 *
 * - *What did this customer agree to on the day they signed up?* — `forUser()`, then the version's
 *   stored HTML, which is the text as published rather than the text as it now reads.
 * - *Who has not accepted the current terms?* — `usersNeedingAcceptance()`, which is what makes a
 *   re-acceptance prompt possible at all.
 */
class Acceptance extends Component
{
    public const CONTEXT_REGISTRATION = 'registration';
    public const CONTEXT_CHECKOUT = 'checkout';
    public const CONTEXT_FORM = 'form';
    public const CONTEXT_PROMPT = 'prompt';
    public const CONTEXT_MANUAL = 'manual';

    /**
     * Record an acceptance of a policy's current published version.
     *
     * Returns null for an unpublished policy rather than inventing a version to point at. An
     * acceptance of a draft is not evidence of anything, and storing one would put a row in the
     * table that can never be shown to anybody.
     */
    public function record(
        Policy $policy,
        string $context = self::CONTEXT_MANUAL,
        ?string $reference = null,
        array $evidence = [],
        ?User $user = null,
    ): ?AcceptanceRecord {
        if (!$policy->publishedVersionId) {
            return null;
        }

        return $this->recordVersion($policy, $policy->publishedVersionId, $context, $reference, $evidence, $user);
    }

    /**
     * Record an acceptance of a *named* version.
     *
     * This is the form the agreement checkbox uses. A policy can be republished between the page
     * rendering and the form posting, and the version that was on screen — the one the signature
     * names — is the one the person actually read. Binding to the current pointer instead would
     * record an agreement to text they were never shown.
     */
    public function recordVersion(
        Policy $policy,
        int $versionId,
        string $context = self::CONTEXT_MANUAL,
        ?string $reference = null,
        array $evidence = [],
        ?User $user = null,
    ): ?AcceptanceRecord {
        $version = VersionRecord::findOne(['id' => $versionId, 'policyId' => $policy->id]);

        if (!$version) {
            return null;
        }

        $plugin = Plugin::getInstance();
        $settings = $plugin->getSettings();
        $user ??= Craft::$app->getUser()->getIdentity();

        $record = new AcceptanceRecord();
        $record->policyId = $policy->id;
        $record->siteId = $policy->siteId;
        $record->versionId = $versionId;
        $record->userId = $user?->id;
        $record->token = $plugin->consent->token();
        $record->context = $context;
        $record->reference = $reference;
        $record->evidence = Json::encode(array_merge([
            'policy' => $policy->handle,
            'version' => (int)$version->num,
            'at' => (new \DateTime())->format(\DateTime::ATOM),
        ], $evidence));
        $record->ipHash = $settings->recordIp ? $this->ipHash() : null;
        $record->userAgent = $this->userAgent();

        return $record->save() ? $record : null;
    }

    /** Whether this user, or this browser, has accepted the policy's current version. */
    public function hasAccepted(Policy $policy, ?User $user = null, ?string $token = null): bool
    {
        if (!$policy->publishedVersionId) {
            return false;
        }

        $user ??= Craft::$app->getUser()->getIdentity();
        $token ??= Plugin::getInstance()->consent->token();

        $query = AcceptanceRecord::find()->where(['versionId' => $policy->publishedVersionId]);

        $identity = ['or'];

        if ($user) {
            $identity[] = ['userId' => $user->id];
        }

        if ($token) {
            $identity[] = ['token' => $token];
        }

        if (count($identity) === 1) {
            return false;
        }

        return $query->andWhere($identity)->exists();
    }

    /**
     * Policies this user still has to accept.
     *
     * Only versions flagged `requiresAcceptance` count. Every published version being a
     * re-prompt would train people to click the box without reading, which is the exact failure
     * the record is supposed to protect against.
     *
     * @return Policy[]
     */
    public function outstandingFor(?User $user = null, ?int $siteId = null): array
    {
        $plugin = Plugin::getInstance();
        $user ??= Craft::$app->getUser()->getIdentity();
        $token = $plugin->consent->token();
        $outstanding = [];

        foreach ($plugin->policies->all($siteId) as $policy) {
            if (!$policy->publishedVersionId) {
                continue;
            }

            $version = VersionRecord::findOne($policy->publishedVersionId);

            if (!$version || !$version->requiresAcceptance) {
                continue;
            }

            if (!$this->hasAccepted($policy, $user, $token)) {
                $outstanding[] = $policy;
            }
        }

        return $outstanding;
    }

    /** @return AcceptanceRecord[] newest first */
    public function forUser(User $user, int $limit = 100): array
    {
        /** @var AcceptanceRecord[] $records */
        $records = AcceptanceRecord::find()
            ->where(['userId' => $user->id])
            ->orderBy(['dateCreated' => SORT_DESC])
            ->limit($limit)
            ->all();

        return $records;
    }

    /** @return AcceptanceRecord[] newest first */
    public function forPolicy(Policy $policy, ?int $versionId = null, int $limit = 100, int $offset = 0): array
    {
        $query = AcceptanceRecord::find()
            ->where(['policyId' => $policy->id, 'siteId' => $policy->siteId])
            ->orderBy(['dateCreated' => SORT_DESC])
            ->limit($limit)
            ->offset($offset);

        if ($versionId !== null) {
            $query->andWhere(['versionId' => $versionId]);
        }

        /** @var AcceptanceRecord[] $records */
        $records = $query->all();

        return $records;
    }

    public function countForPolicy(Policy $policy, ?int $versionId = null): int
    {
        $query = AcceptanceRecord::find()->where(['policyId' => $policy->id, 'siteId' => $policy->siteId]);

        if ($versionId !== null) {
            $query->andWhere(['versionId' => $versionId]);
        }

        return (int)$query->count();
    }

    /**
     * Registered users who have not accepted the current version.
     *
     * @return User[]
     */
    public function usersNeedingAcceptance(Policy $policy, int $limit = 500): array
    {
        if (!$policy->publishedVersionId) {
            return [];
        }

        $accepted = AcceptanceRecord::find()
            ->select(['userId'])
            ->where(['versionId' => $policy->publishedVersionId])
            ->andWhere(['not', ['userId' => null]])
            ->column();

        $query = User::find()->status(null)->limit($limit);

        if ($accepted) {
            $query->id(array_merge(['not'], array_map('intval', $accepted)));
        }

        return $query->all();
    }

    /**
     * Acceptances as CSV rows, for the export a lawyer eventually asks for.
     *
     * @return array<int, array<int, string>>
     */
    public function export(Policy $policy): array
    {
        $rows = [['Date', 'Version', 'User ID', 'Username', 'Email', 'Context', 'Reference', 'Token', 'IP hash']];

        /** @var AcceptanceRecord[] $records */
        $records = AcceptanceRecord::find()
            ->where(['policyId' => $policy->id, 'siteId' => $policy->siteId])
            ->orderBy(['dateCreated' => SORT_ASC])
            ->all();

        $versions = [];
        $users = [];

        foreach ($records as $record) {
            $versions[$record->versionId] ??= Plugin::getInstance()->policies->versionNumber($record->versionId);

            $user = null;

            if ($record->userId) {
                $users[$record->userId] ??= Craft::$app->getUsers()->getUserById($record->userId);
                $user = $users[$record->userId];
            }

            $rows[] = [
                (string)$record->dateCreated,
                (string)($versions[$record->versionId] ?? ''),
                (string)($record->userId ?? ''),
                (string)($user->username ?? ''),
                (string)($user->email ?? ''),
                (string)$record->context,
                (string)$record->reference,
                (string)$record->token,
                (string)$record->ipHash,
            ];
        }

        return $rows;
    }

    /**
     * Prune old acceptances.
     *
     * Off by default, and it stays off unless somebody sets a retention period on purpose: an
     * acceptance record exists to be produced years later, and deleting it on a schedule defeats
     * the reason for collecting it in the first place.
     */
    public function prune(): int
    {
        $days = (int)Plugin::getInstance()->getSettings()->acceptanceRetentionDays;

        if ($days <= 0) {
            return 0;
        }

        $cutoff = (new \DateTime())->modify("-{$days} days");

        return (int)Craft::$app->getDb()->createCommand()
            ->delete(AcceptanceRecord::tableName(), ['<', 'dateCreated', Db::prepareDateForDb($cutoff)])
            ->execute();
    }

    private function ipHash(): ?string
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest()) {
            return null;
        }

        $ip = $request->getUserIP();

        return $ip ? hash_hmac('sha256', $ip, Craft::$app->getConfig()->getGeneral()->securityKey) : null;
    }

    private function userAgent(): ?string
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest()) {
            return null;
        }

        $agent = $request->getUserAgent();

        return $agent === null ? null : mb_substr($agent, 0, 500);
    }
}
