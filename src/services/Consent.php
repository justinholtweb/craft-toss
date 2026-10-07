<?php

namespace justinholtweb\toss\services;

use Craft;
use craft\base\Component;
use craft\helpers\Db;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use craft\web\Response;
use justinholtweb\toss\models\ConsentState;
use justinholtweb\toss\models\ScriptEntry;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\ConsentRecord;
use justinholtweb\toss\records\ScriptRecord;
use yii\web\Cookie;

/**
 * Cookie consent, and the script inventory it gates.
 *
 * **Consent that does not gate anything is theatre.** A banner that sets a cookie and lets Google
 * Analytics fire regardless is worse than no banner: it makes a promise the site does not keep,
 * in writing, on every page. So the tags live here as *data*, and nothing outside the necessary
 * category reaches the browser as an executable script until a category has been granted.
 *
 * The mechanism is a single JSON island. Gated tags are JSON-encoded with `JSON_HEX_TAG`, which
 * means a tag whose own body contains `</script>` cannot terminate the island early — the trick
 * that breaks the usual `type="text/plain"` approach the moment somebody pastes a real vendor
 * snippet in.
 *
 * Consent is stored against an opaque token in a first-party cookie, not against a user: most
 * people deciding are not signed in, and the ones who are decided before they signed in.
 */
class Consent extends Component
{
    private array $_scripts = [];
    private ?ConsentState $_state = null;
    private ?string $_token = null;

    // ---------------------------------------------------------------------------------------
    // The inventory
    // ---------------------------------------------------------------------------------------

    /**
     * Enabled tags for a site, with a per-site row winning over the all-sites row of the same key.
     *
     * @return ScriptEntry[]
     */
    public function scripts(?int $siteId = null): array
    {
        $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;

        if (isset($this->_scripts[$siteId])) {
            return $this->_scripts[$siteId];
        }

        $rows = ScriptRecord::find()
            ->where(['enabled' => true])
            ->andWhere(['or', ['siteId' => null], ['siteId' => $siteId]])
            ->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC])
            ->all();

        $byKey = [];

        foreach ($rows as $row) {
            $entry = $this->toEntry($row);

            // A site-specific row replaces the global one. Ordering the query by siteId would
            // work on MySQL and not on Postgres, so the precedence is decided here instead.
            if (isset($byKey[$entry->key]) && $entry->siteId === null) {
                continue;
            }

            $byKey[$entry->key] = $entry;
        }

        return $this->_scripts[$siteId] = array_values($byKey);
    }

    /** @return ScriptEntry[] every row, enabled or not, for the CP */
    public function allScripts(?int $siteId = null): array
    {
        $query = ScriptRecord::find()->orderBy(['sortOrder' => SORT_ASC, 'id' => SORT_ASC]);

        if ($siteId !== null) {
            $query->andWhere(['or', ['siteId' => null], ['siteId' => $siteId]]);
        }

        return array_map(fn(ScriptRecord $r) => $this->toEntry($r), $query->all());
    }

    public function script(int $id): ?ScriptEntry
    {
        $record = ScriptRecord::findOne($id);

        return $record ? $this->toEntry($record) : null;
    }

    /** @return array<string, ScriptEntry[]> grouped by category, in the settings' display order */
    public function scriptsByCategory(?int $siteId = null): array
    {
        $grouped = [];

        foreach (Plugin::getInstance()->getSettings()->consentCategories as $category) {
            $grouped[$category] = [];
        }

        foreach ($this->scripts($siteId) as $script) {
            $grouped[$script->category][] = $script;
        }

        return array_filter($grouped);
    }

    public function saveScript(ScriptEntry $entry): bool
    {
        if (!$entry->validate()) {
            return false;
        }

        $record = $entry->id ? ScriptRecord::findOne($entry->id) : null;
        $record ??= new ScriptRecord();

        $record->scriptKey = $entry->key ?: 'custom-' . StringHelper::randomString(8);
        $record->name = $entry->name;
        $record->category = $entry->category;
        $record->placement = $entry->placement;
        $record->code = $entry->code;
        $record->params = Json::encode($entry->params);
        $record->cookies = Json::encode(array_values($entry->cookies));
        $record->privacyUrl = $entry->privacyUrl;
        $record->purpose = $entry->purpose;
        $record->siteId = $entry->siteId;
        $record->enabled = $entry->enabled;
        $record->custom = $entry->custom;
        $record->sortOrder = $entry->sortOrder;

        if (!$record->save()) {
            return false;
        }

        $entry->id = $record->id;
        $this->_scripts = [];

        // No explicit bump: `currentRevision()` reads the inventory's own timestamp, so the
        // vendor list changing already invalidates consent given to the old one.
        return true;
    }

    public function deleteScript(int $id): bool
    {
        $record = ScriptRecord::findOne($id);

        if (!$record) {
            return false;
        }

        $deleted = (bool)$record->delete();

        if ($deleted) {
            $this->_scripts = [];
        }

        return $deleted;
    }

    /** Add a preset from the library as a new inventory row. */
    public function addPreset(string $presetKey, array $params = [], ?int $siteId = null): ?ScriptEntry
    {
        $preset = Plugin::getInstance()->library->scriptPreset($presetKey);

        if (!$preset) {
            return null;
        }

        $entry = new ScriptEntry();
        $entry->key = $presetKey;
        $entry->name = (string)$preset['name'];
        $entry->category = (string)$preset['category'];
        $entry->placement = (string)$preset['placement'];
        $entry->code = (string)($preset['code'] ?? '');
        $entry->params = $params;
        $entry->cookies = (array)($preset['cookies'] ?? []);
        $entry->privacyUrl = $preset['privacyUrl'] ?? null;
        $entry->purpose = $preset['note'] ?? null;
        $entry->siteId = $siteId;
        $entry->custom = false;
        $entry->sortOrder = 100;

        return $this->saveScript($entry) ? $entry : null;
    }

    // ---------------------------------------------------------------------------------------
    // The decision
    // ---------------------------------------------------------------------------------------

    /**
     * The consent revision.
     *
     * Two parts, and only one of them is stored: a manual counter an admin can bump, plus a value
     * **derived from the inventory itself** — the minute of the most recent change to any tag.
     * Deriving it is what removes the need to write project config every time somebody adds a
     * pixel, and a runtime counter pushed through project config is a change that a deploy then
     * reverts, so an editor adding a tag on production would silently un-ask everybody.
     *
     * Removing a tag can lower the derived part, which does not re-ask anybody. That is correct:
     * consenting to a list of vendors covers a shorter list.
     */
    public function currentRevision(): int
    {
        $base = max(1, (int)Plugin::getInstance()->getSettings()->consentRevision);

        $latest = ScriptRecord::find()->max('dateUpdated');
        $derived = $latest ? (int)floor((int)strtotime((string)$latest) / 60) : 0;

        return $base + $derived;
    }

    /**
     * Bump the manual half of the revision, so that everybody is asked again on purpose.
     *
     * Only for a deliberate "ask everyone again" — adding or editing a tag already moves the
     * derived half, with no write at all.
     */
    public function bumpRevision(): void
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->getSettings();

        $plugin->saveSettings(['consentRevision' => max(1, (int)$settings->consentRevision) + 1]);
    }

    /** What this visitor has consented to. */
    public function state(?int $siteId = null): ConsentState
    {
        if ($this->_state !== null) {
            return $this->_state;
        }

        $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;
        $settings = Plugin::getInstance()->getSettings();

        $state = new ConsentState();
        $state->revision = $this->currentRevision();
        $state->token = $this->token();

        $cookie = $this->readCookie();

        if (is_array($cookie)) {
            $state->granted = array_values(array_unique(array_merge(['necessary'], (array)($cookie['granted'] ?? []))));
            $state->decided = (bool)($cookie['decided'] ?? false);
            $state->revision = (int)($cookie['revision'] ?? $state->revision);
            $state->source = 'cookie';
        }

        // A Global Privacy Control signal is a standing opt-out. It wins over a stored grant,
        // because the visitor is telling us now and the cookie is telling us what they said then.
        if ($settings->honorGpc && $this->gpcRequested()) {
            $state->granted = array_values(array_diff($state->granted, ['marketing']));
            $state->source = 'gpc';
        }

        return $this->_state = $state;
    }

    /** Whether a category may run right now. */
    public function allows(string $category, ?int $siteId = null): bool
    {
        return $this->state($siteId)->allows($category);
    }

    /**
     * Record a decision: cookie always, database when logging is on.
     *
     * @param string[] $granted
     */
    public function record(array $granted, string $source = 'banner', ?int $siteId = null): ConsentState
    {
        $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;
        $settings = Plugin::getInstance()->getSettings();

        $allowed = $settings->consentCategories;
        $granted = array_values(array_unique(array_merge(
            ['necessary'],
            array_intersect(array_map('strval', $granted), $allowed)
        )));

        $state = new ConsentState();
        $state->token = $this->token();
        $state->granted = $granted;
        $state->decided = true;
        $state->revision = $this->currentRevision();
        $state->source = $source;

        $this->writeCookie($state);
        $this->_state = $state;

        if ($settings->logConsent) {
            $record = ConsentRecord::findOne(['token' => $state->token, 'siteId' => $siteId])
                ?? new ConsentRecord(['token' => $state->token, 'siteId' => $siteId]);

            $record->categories = Json::encode($granted);
            $record->revision = $state->revision;
            $record->source = $source;
            $record->userId = Craft::$app->getUser()->getIdentity()?->id;
            $record->ipHash = $this->ipHash();
            $record->userAgent = $this->userAgent();
            $record->save(false);
        }

        return $state;
    }

    /** Prune consent rows older than the retention setting. Returns how many went. */
    public function prune(): int
    {
        $days = (int)Plugin::getInstance()->getSettings()->consentRetentionDays;

        if ($days <= 0) {
            return 0;
        }

        $cutoff = (new \DateTime())->modify("-{$days} days");

        return (int)Craft::$app->getDb()->createCommand()
            ->delete(ConsentRecord::tableName(), ['<', 'dateUpdated', Db::prepareDateForDb($cutoff)])
            ->execute();
    }

    // ---------------------------------------------------------------------------------------
    // Rendering
    // ---------------------------------------------------------------------------------------

    /**
     * Tags for one placement.
     *
     * Necessary tags go out as themselves. Everything else goes into the JSON island, where it
     * cannot execute, cannot be found by a scraper looking for a pixel, and cannot terminate the
     * surrounding script element no matter what the vendor's snippet contains.
     */
    public function renderTags(string $placement, ?int $siteId = null): string
    {
        $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;

        $immediate = '';
        $gated = [];

        foreach ($this->scripts($siteId) as $script) {
            if ($script->placement !== $placement || !$script->hasCode()) {
                continue;
            }

            if ($script->isNecessary()) {
                $immediate .= $script->renderedCode();

                continue;
            }

            $gated[] = [
                'key' => $script->key,
                'category' => $script->category,
                // Every gated tag ships, whatever this visitor decided, and none is marked as
                // granted: the page may be served from a static cache to somebody else. The
                // runtime releases them from the visitor's own state.
                'html' => $script->renderedCode(),
            ];
        }

        if ($gated === []) {
            return $immediate;
        }

        $json = Json::encode($gated, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        return $immediate . Html::tag('script', $json, [
            'type' => 'application/json',
            'class' => 'toss-tags',
            'data' => [
                'placement' => $placement,
                'cookie' => Plugin::getInstance()->getSettings()->consentCookieName,
                'state-endpoint' => Craft::$app->getConfig()->getGeneral()->actionTrigger . '/toss/consent/state',
            ],
        ]);
    }

    /**
     * The token this visitor is identified by, minted on first need and **memoized**.
     *
     * Without the memo, a visitor with no cookie yet — the first request, and every console
     * request — gets a different token from each call, so an acceptance recorded under one token
     * is invisible to the check that runs a moment later under another.
     */
    public function token(): string
    {
        if ($this->_token !== null) {
            return $this->_token;
        }

        $cookie = $this->readCookie();

        if (is_array($cookie) && !empty($cookie['token'])) {
            return $this->_token = (string)$cookie['token'];
        }

        return $this->_token = StringHelper::UUID();
    }

    public function gpcRequested(): bool
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest()) {
            return false;
        }

        return $request->getHeaders()->get('Sec-GPC') === '1';
    }

    // ---------------------------------------------------------------------------------------

    private function toEntry(ScriptRecord $record): ScriptEntry
    {
        $entry = new ScriptEntry();
        $entry->id = $record->id;
        $entry->key = $record->scriptKey;
        $entry->name = $record->name;
        $entry->category = $record->category;
        $entry->placement = $record->placement;
        $entry->code = (string)$record->code;
        $entry->params = (array)(Json::decodeIfJson((string)$record->params) ?: []);
        $entry->cookies = (array)(Json::decodeIfJson((string)$record->cookies) ?: []);
        $entry->privacyUrl = $record->privacyUrl;
        $entry->purpose = $record->purpose;
        $entry->siteId = $record->siteId;
        $entry->enabled = (bool)$record->enabled;
        $entry->custom = (bool)$record->custom;
        $entry->sortOrder = (int)$record->sortOrder;

        return $entry;
    }

    private function readCookie(): ?array
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest()) {
            return null;
        }

        $name = Plugin::getInstance()->getSettings()->consentCookieName;
        $raw = $request->getCookies()->getValue($name);

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = Json::decodeIfJson($raw);

        return is_array($decoded) ? $decoded : null;
    }

    private function writeCookie(ConsentState $state): void
    {
        $response = Craft::$app->getResponse();

        if (!$response instanceof Response) {
            return;
        }

        $settings = Plugin::getInstance()->getSettings();

        $response->getCookies()->add(new Cookie([
            'name' => $settings->consentCookieName,
            'value' => Json::encode([
                'token' => $state->token,
                'granted' => $state->granted,
                'decided' => $state->decided,
                'revision' => $state->revision,
            ]),
            'expire' => time() + max(1, $settings->consentCookieDays) * 86400,
            'httpOnly' => false,
            'sameSite' => Cookie::SAME_SITE_LAX,
            'secure' => Craft::$app->getRequest()->getIsSecureConnection(),
            'path' => '/',
        ]));
    }

    private function ipHash(): ?string
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest()) {
            return null;
        }

        $ip = $request->getUserIP();

        if (!$ip) {
            return null;
        }

        // Keyed with the install's security key, so the hashes are useless outside this site and
        // cannot be reversed with a rainbow table over the four billion IPv4 addresses.
        return hash_hmac('sha256', $ip, Craft::$app->getConfig()->getGeneral()->securityKey);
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
