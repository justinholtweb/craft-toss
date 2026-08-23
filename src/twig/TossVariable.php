<?php

namespace justinholtweb\toss\twig;

use Craft;
use craft\elements\User;
use craft\helpers\Template;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\kits\AgreementKit;
use justinholtweb\toss\kits\EndorsementKit;
use justinholtweb\toss\kits\FooterLinksKit;
use justinholtweb\toss\models\ConsentState;
use justinholtweb\toss\Plugin;
use Twig\Markup;
use yii\base\BaseObject;

/**
 * `craft.toss` — everything a template needs.
 *
 * Every kit is reachable from here as well as from automatic injection, because a designer who
 * wants the footer links inside their own `<footer>` should not have to choose between placing
 * them properly and having them at all.
 */
class TossVariable extends BaseObject
{
    public function policy(string $handle, ?int $siteId = null): ?Policy
    {
        return Plugin::getInstance()->policies->findByHandle($handle, $siteId);
    }

    public function type(string $policyType, ?int $siteId = null): ?Policy
    {
        return Plugin::getInstance()->policies->findByType($policyType, $siteId);
    }

    /** @return Policy[] published policies only, because a link to a draft is a 404 */
    public function policies(?int $siteId = null): array
    {
        return array_values(array_filter(
            Plugin::getInstance()->policies->all($siteId),
            static fn(Policy $p) => (bool)$p->publishedVersionId
        ));
    }

    public function url(string $handle, ?int $siteId = null): ?string
    {
        $policy = $this->policy($handle, $siteId);

        return $policy && $policy->publishedVersionId ? $policy->getUrl() : null;
    }

    /** The published text. Never recompiles — what is on the page is what was published. */
    public function render(string $handle, ?int $siteId = null): Markup
    {
        $policy = $this->policy($handle, $siteId);

        return $policy ? Plugin::getInstance()->renderer->html($policy) : Template::raw('');
    }

    public function tableOfContents(string $handle, ?int $siteId = null): array
    {
        $policy = $this->policy($handle, $siteId);

        return $policy ? Plugin::getInstance()->renderer->tableOfContents($policy) : [];
    }

    public function effectiveDate(string $handle, ?int $siteId = null): ?\DateTime
    {
        $policy = $this->policy($handle, $siteId);

        return $policy ? Plugin::getInstance()->renderer->effectiveDate($policy) : null;
    }

    public function version(string $handle, ?int $siteId = null): ?int
    {
        return $this->policy($handle, $siteId)?->versionNumber();
    }

    // ---------------------------------------------------------------------------------------
    // Kits
    // ---------------------------------------------------------------------------------------

    public function footerLinks(): Markup
    {
        $kit = Plugin::getInstance()->kits->get(FooterLinksKit::handle());

        return Template::raw($kit && $kit->isEnabled() ? $kit->render(FooterLinksKit::PLACEMENT_BODY_END) : '');
    }

    /** The raw list, for a template that would rather mark the links up itself. */
    public function links(?int $siteId = null): array
    {
        $kit = Plugin::getInstance()->kits->get(FooterLinksKit::handle());

        return $kit instanceof FooterLinksKit ? $kit->links($siteId) : [];
    }

    public function disclosure(): Markup
    {
        $kit = Plugin::getInstance()->kits->get(EndorsementKit::handle());

        return Template::raw($kit instanceof EndorsementKit && $kit->isEnabled() ? $kit->disclosure() : '');
    }

    /** An “I agree to the …” checkbox, signed so the posted value cannot be invented. */
    public function agreement(string $handle, array $options = []): Markup
    {
        $kit = Plugin::getInstance()->kits->get(AgreementKit::handle());

        return Template::raw($kit instanceof AgreementKit && $kit->isEnabled() ? $kit->checkbox($handle, $options) : '');
    }

    // ---------------------------------------------------------------------------------------
    // Consent and acceptance
    // ---------------------------------------------------------------------------------------

    public function consent(?int $siteId = null): ConsentState
    {
        return Plugin::getInstance()->consent->state($siteId);
    }

    /** `{% if craft.toss.allows('analytics') %}` — the check to put around your own tags. */
    public function allows(string $category, ?int $siteId = null): bool
    {
        return Plugin::getInstance()->consent->allows($category, $siteId);
    }

    public function hasAccepted(string $handle, ?User $user = null, ?int $siteId = null): bool
    {
        $policy = $this->policy($handle, $siteId);

        return $policy && Plugin::getInstance()->acceptance->hasAccepted($policy, $user);
    }

    /** @return Policy[] policies the current visitor still has to accept */
    public function outstanding(?int $siteId = null): array
    {
        return Plugin::getInstance()->acceptance->outstandingFor(null, $siteId);
    }

    /** Whether anything at all is out of date, for a template that wants to say so. */
    public function isStale(?int $siteId = null): bool
    {
        return Plugin::getInstance()->policies->stale($siteId) !== [];
    }
}
