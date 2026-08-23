<?php

namespace justinholtweb\toss\kits;

use Craft;
use craft\helpers\Html;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\services\Acceptance;

/**
 * The "I agree to the terms" checkbox, and the record it leaves behind.
 *
 * The checkbox posts `tossAccept[]` carrying a **signed** `policyId:versionId` pair. Signing it
 * matters: without a signature the field is a free-form claim that any visitor can post, and an
 * acceptance record you cannot trust is worse than none, because it will be produced in a dispute
 * as though it meant something.
 *
 * ## When the acceptance is recorded
 *
 * At the end of the request, and **only if the response is a redirect**. Craft redirects a
 * successful POST and re-renders a failed one, so this records an agreement to terms exactly when
 * the thing the visitor was agreeing as part of actually succeeded. A registration that failed
 * validation leaves no record, which is right — nobody registered.
 *
 * The trade is that a form which returns JSON rather than redirecting has to record its own
 * acceptance through `toss/acceptance/record`. That is documented rather than papered over.
 */
class AgreementKit extends Kit
{
    public static function handle(): string
    {
        return 'agreement';
    }

    public static function displayName(): string
    {
        return 'Agreement checkboxes';
    }

    public static function description(): string
    {
        return 'An “I agree” checkbox for your forms, and a record of who agreed to which version.';
    }

    public static function placements(): array
    {
        return [self::PLACEMENT_BODY_END];
    }

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'label' => 'I agree to the {policy}',
            'required' => true,
            'promptOutstanding' => true,
            'promptMessage' => 'We have updated our {policy}. Please read and accept it to carry on.',
        ];
    }

    /**
     * The checkbox for one policy.
     *
     * Returns an empty string for an unpublished policy rather than a checkbox pointing at
     * nothing — a form asking somebody to agree to a draft is asking them to agree to nothing.
     */
    public function checkbox(string $handle, array $options = []): string
    {
        $plugin = Plugin::getInstance();
        $policy = $plugin->policies->findByHandle($handle, $this->siteId());

        if (!$policy || !$policy->publishedVersionId) {
            return '';
        }

        $label = (string)($options['label'] ?? $this->setting('label'));
        $required = (bool)($options['required'] ?? $this->setting('required', true));
        $url = $policy->getUrl();

        $linked = $url
            ? Html::a(Html::encode((string)$policy->title), $url, ['target' => '_blank', 'rel' => 'noopener'])
            : Html::encode((string)$policy->title);

        $text = str_replace('{policy}', $linked, Html::encode($label));
        // The label is escaped first and the link put back afterwards, so a label containing
        // markup cannot inject anything while `{policy}` still becomes a real link.
        $id = 'toss-agree-' . $policy->handle;

        $input = Html::tag('input', '', array_filter([
            'type' => 'checkbox',
            'name' => 'tossAccept[]',
            'value' => $this->sign($policy->id, $policy->publishedVersionId),
            'id' => $id,
            'required' => $required,
            'class' => $options['class'] ?? null,
        ], static fn($v) => $v !== false && $v !== null));

        return Html::tag('label', $input . ' ' . Html::tag('span', $text), [
            'for' => $id,
            'class' => 'toss-agree',
        ]);
    }

    public function render(string $placement): string
    {
        if (!$this->setting('promptOutstanding', true)) {
            return '';
        }

        $outstanding = Plugin::getInstance()->acceptance->outstandingFor(null, $this->siteId());

        if ($outstanding === []) {
            return '';
        }

        $policy = $outstanding[0];
        $link = $policy->getUrl()
            ? Html::a(Html::encode((string)$policy->title), $policy->getUrl())
            : Html::encode((string)$policy->title);

        $message = str_replace('{policy}', $link, Html::encode((string)$this->setting('promptMessage')));

        return Html::tag('div',
            Html::tag('span', $message, ['class' => 'toss-bar__text'])
            . Html::button('I accept', [
                'type' => 'button',
                'class' => 'toss-bar__button',
                'data' => [
                    'toss-accept' => $this->sign($policy->id, $policy->publishedVersionId),
                    'toss-endpoint' => Craft::$app->getConfig()->getGeneral()->actionTrigger . '/toss/acceptance/record',
                ],
            ]),
            [
                'class' => 'toss-bar toss-bar--top toss-bar--prompt',
                'role' => 'alert',
                'data' => ['toss-notice' => 'acceptance:' . $policy->handle . ':' . $policy->versionNumber()],
                'hidden' => true,
            ]
        );
    }

    /** Sign a policy/version pair so a posted value cannot be invented. */
    public function sign(int $policyId, int $versionId): string
    {
        return Craft::$app->getSecurity()->hashData($policyId . ':' . $versionId);
    }

    /**
     * @return array{0: int, 1: int}|null the policy and version ids, or null if the value was
     *                                    tampered with or is not a pair
     */
    public function verify(string $signed): ?array
    {
        $raw = Craft::$app->getSecurity()->validateData($signed);

        if ($raw === false || !str_contains($raw, ':')) {
            return null;
        }

        [$policyId, $versionId] = explode(':', $raw, 2);

        if (!ctype_digit($policyId) || !ctype_digit($versionId)) {
            return null;
        }

        return [(int)$policyId, (int)$versionId];
    }

    /**
     * Record everything a successful request agreed to.
     *
     * @return int how many acceptances were written
     */
    public function recordPosted(string $context = Acceptance::CONTEXT_FORM, ?string $reference = null): int
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest() || !$request->getIsPost()) {
            return 0;
        }

        $posted = $request->getBodyParam('tossAccept');

        if (!is_array($posted) || $posted === []) {
            return 0;
        }

        $plugin = Plugin::getInstance();
        $written = 0;

        foreach ($posted as $signed) {
            $pair = is_string($signed) ? $this->verify($signed) : null;

            if ($pair === null) {
                continue;
            }

            [$policyId, $versionId] = $pair;

            $policy = Craft::$app->getElements()->getElementById($policyId, Policy::class, $this->siteId());

            if (!$policy) {
                continue;
            }

            $record = $plugin->acceptance->recordVersion(
                $policy,
                $versionId,
                $context,
                $reference ?? $request->getFullPath(),
                ['signed' => true],
            );

            if ($record) {
                $written++;
            }
        }

        return $written;
    }
}
