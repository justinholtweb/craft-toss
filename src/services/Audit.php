<?php

namespace justinholtweb\toss\services;

use Craft;
use craft\base\Component;
use craft\helpers\UrlHelper;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\helpers\Conditions;
use justinholtweb\toss\kits\CookieConsentKit;
use justinholtweb\toss\kits\FooterLinksKit;
use justinholtweb\toss\models\Finding;
use justinholtweb\toss\Plugin;

/**
 * What is wrong, worst first, with what to do about it.
 *
 * Every finding carries a remedy and, where there is one, a link straight to the screen that
 * fixes it. A compliance screen that lists problems without saying what to do trains people to
 * ignore it, and an ignored audit is worse than no audit because it looks like coverage.
 *
 * The checks are ordered by what actually bites: a promise the site is breaking (a cookie policy
 * that says consent is required while every tag fires anyway) outranks a policy that is merely
 * out of date, which outranks a setting somebody might have meant.
 */
class Audit extends Component
{
    /** @return Finding[] worst first */
    public function findings(?int $siteId = null): array
    {
        $siteId ??= Craft::$app->getSites()->getCurrentSite()->id;
        $plugin = Plugin::getInstance();

        $findings = array_merge(
            $this->checkPolicies($siteId),
            $this->checkConsent($siteId),
            $this->checkQuestionnaire($siteId),
            $this->checkDiscoverability($siteId),
            $this->checkLibrary(),
        );

        usort($findings, static fn(Finding $a, Finding $b) => [$a->weight(), $a->key] <=> [$b->weight(), $b->key]);

        return $findings;
    }

    public function problemCount(?int $siteId = null): int
    {
        return count(array_filter($this->findings($siteId), static fn(Finding $f) => $f->isProblem()));
    }

    // ---------------------------------------------------------------------------------------

    private function checkPolicies(int $siteId): array
    {
        $plugin = Plugin::getInstance();
        $policies = $plugin->policies->all($siteId);
        $findings = [];

        $byType = [];

        foreach ($policies as $policy) {
            $byType[$policy->policyType] = $policy;
        }

        if (!isset($byType['privacy'])) {
            $findings[] = $this->finding(
                Finding::SEVERITY_CRITICAL,
                'no-privacy-policy',
                'There is no privacy policy',
                'Every US state with a privacy law, and CalOPPA before them, requires a commercial website that collects personal information to post one.',
                'Create a privacy policy from the Policies screen. The questionnaire fills most of it in.',
                UrlHelper::cpUrl('toss/policies'),
                'Create one'
            );
        }

        foreach ($policies as $policy) {
            if (!$policy->publishedVersionId) {
                $findings[] = $this->finding(
                    Finding::SEVERITY_CRITICAL,
                    'unpublished:' . $policy->handle,
                    sprintf('“%s” has never been published', $policy->title),
                    'It exists in the control panel and serves nothing to visitors.',
                    'Open it, check the text, and publish it.',
                    $policy->getCpEditUrl(),
                    'Open'
                );

                continue;
            }

            if ($policy->isStale()) {
                $reasons = $plugin->policies->driftReasons($policy);

                $findings[] = $this->finding(
                    Finding::SEVERITY_WARNING,
                    'stale:' . $policy->handle,
                    sprintf('“%s” is out of date', $policy->title),
                    $reasons === []
                        ? 'What is published no longer matches what would be generated now.'
                        : implode(' ', array_slice($reasons, 0, 3)),
                    'Review the diff and publish a new version.',
                    $policy->getCpEditUrl(),
                    'Review'
                );
            }

            $warnings = array_filter((array)$policy->warnings, static fn($w) => !str_starts_with((string)$w, 'missing:'));

            if ($warnings !== []) {
                $findings[] = $this->finding(
                    Finding::SEVERITY_WARNING,
                    'warnings:' . $policy->handle,
                    sprintf('“%s” compiled with warnings', $policy->title),
                    implode(' ', array_map('strval', array_slice($warnings, 0, 3))),
                    'Answer the questions the missing text depends on, or edit the clause.',
                    $policy->getCpEditUrl(),
                    'Open'
                );
            }

            if ($policy->policyType === 'dmca') {
                $registered = $plugin->questionnaire->answers($siteId)['dmca.registered'] ?? false;

                if (!Conditions::isTruthy($registered)) {
                    $findings[] = $this->finding(
                        Finding::SEVERITY_WARNING,
                        'dmca-unregistered',
                        'The DMCA agent is not registered',
                        'Safe harbour under §512 depends on a designated agent registered with the US Copyright Office. Publishing the policy without registering the agent gets you the paperwork and none of the protection.',
                        'Register the agent at dmca.copyright.gov, then answer yes in the questionnaire.',
                        UrlHelper::cpUrl('toss/questionnaire'),
                        'Questionnaire'
                    );
                }
            }
        }

        foreach ($plugin->policies->suggestedTypes($siteId) as $key => $definition) {
            $findings[] = $this->finding(
                Finding::SEVERITY_WARNING,
                'missing-type:' . $key,
                sprintf('You probably need a %s', lcfirst($definition['name'])),
                (string)($definition['summary'] ?? '') . ' Your answers say this applies to you.',
                'Create it from the Policies screen, or ignore this if it genuinely does not apply.',
                UrlHelper::cpUrl('toss/policies'),
                'Create'
            );
        }

        return $findings;
    }

    private function checkConsent(int $siteId): array
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->getSettings();
        $answers = $plugin->questionnaire->answers($siteId);
        $findings = [];

        $gated = array_filter($plugin->consent->scripts($siteId), static fn($s) => !$s->isNecessary() && $s->hasCode());
        $consentOn = $settings->isKitEnabled(CookieConsentKit::handle()) && $plugin->isPro();

        // The worst state a site can be in: the policy promises consent and the tags fire anyway.
        if (Conditions::isTruthy($answers['cookies.consentRequired'] ?? null) && $gated !== [] && !$consentOn) {
            $findings[] = $this->finding(
                Finding::SEVERITY_CRITICAL,
                'consent-promised-not-enforced',
                'Your cookie policy promises consent and nothing is enforcing it',
                sprintf('%d non-essential tag%s will load for every visitor regardless of what they choose.', count($gated), count($gated) === 1 ? '' : 's'),
                'Switch the cookie consent kit on, or change the questionnaire answer so the policy stops promising it.',
                UrlHelper::cpUrl('toss/kits'),
                'Kits'
            );
        }

        if ($gated !== [] && !Conditions::isTruthy($answers['cookies.uses'] ?? null)) {
            $findings[] = $this->finding(
                Finding::SEVERITY_WARNING,
                'cookies-undeclared',
                'You have tracking tags and the questionnaire says you set no cookies',
                'The policies generated from that answer will not mention them.',
                'Answer yes to “does the site set cookies beyond the strictly necessary ones”.',
                UrlHelper::cpUrl('toss/questionnaire'),
                'Questionnaire'
            );
        }

        foreach ($plugin->consent->allScripts($siteId) as $script) {
            $preset = $plugin->library->scriptPreset($script->key);

            if (!$preset || !$script->enabled) {
                continue;
            }

            $missing = $script->missingParams((array)($preset['params'] ?? []));

            if ($missing !== []) {
                $findings[] = $this->finding(
                    Finding::SEVERITY_WARNING,
                    'script-params:' . $script->key,
                    sprintf('“%s” is missing %s', $script->name, implode(' and ', $missing)),
                    'The tag will be injected with the placeholder still in it, which usually means it silently does nothing.',
                    'Fill the value in, or switch the tag off.',
                    UrlHelper::cpUrl('toss/scripts'),
                    'Scripts'
                );
            }
        }

        if ($settings->honorGpc && !$consentOn && $gated !== []) {
            $findings[] = $this->finding(
                Finding::SEVERITY_NOTICE,
                'gpc-without-consent',
                'Global Privacy Control is honoured only for gated tags',
                'A GPC signal removes the marketing category, but with no consent kit running, tags outside the inventory are untouched.',
                'Move any hand-placed marketing tags into the script inventory so they can be gated.',
                UrlHelper::cpUrl('toss/scripts'),
                'Scripts'
            );
        }

        return $findings;
    }

    private function checkQuestionnaire(int $siteId): array
    {
        $plugin = Plugin::getInstance();
        $missing = $plugin->questionnaire->missingRequired($siteId);

        if ($missing === []) {
            return [];
        }

        $labels = array_map(static fn($q) => $q->label, array_slice($missing, 0, 4));

        return [$this->finding(
            Finding::SEVERITY_WARNING,
            'questionnaire-incomplete',
            sprintf('%d required question%s unanswered', count($missing), count($missing) === 1 ? ' is' : 's are'),
            'Missing: ' . implode(', ', $labels) . (count($missing) > 4 ? ', and more.' : '.'),
            'Clauses that depend on an unanswered question drop out silently, so the gap does not show on the page.',
            UrlHelper::cpUrl('toss/questionnaire'),
            'Questionnaire'
        )];
    }

    private function checkDiscoverability(int $siteId): array
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->getSettings();
        $findings = [];

        $published = array_filter($plugin->policies->all($siteId), static fn(Policy $p) => (bool)$p->publishedVersionId);

        if ($published === []) {
            return [];
        }

        if (trim($settings->uriFormat) === '') {
            $findings[] = $this->finding(
                Finding::SEVERITY_CRITICAL,
                'no-uris',
                'Policies have no URLs',
                'The URI format is empty, so no policy is reachable on the front end.',
                'Set a URI format such as legal/{slug} in the plugin settings.',
                UrlHelper::cpUrl('settings/plugins/toss'),
                'Settings'
            );
        } elseif (!$settings->isKitEnabled(FooterLinksKit::handle())) {
            $findings[] = $this->finding(
                Finding::SEVERITY_WARNING,
                'no-footer-links',
                'Nothing links to your legal pages',
                'CalOPPA expects a privacy policy to be conspicuously posted. A page nobody can find is, for every practical purpose, a page that is not there.',
                'Switch the footer links kit on, or link to them from your own template.',
                UrlHelper::cpUrl('toss/kits'),
                'Kits'
            );
        }

        return $findings;
    }

    private function checkLibrary(): array
    {
        $problems = Plugin::getInstance()->library->problems();

        if ($problems === []) {
            return [];
        }

        return [$this->finding(
            Finding::SEVERITY_CRITICAL,
            'library-broken',
            'The clause library has a problem',
            implode(' ', array_slice($problems, 0, 3)),
            'This is a bug in Toss rather than in your configuration. Report it with this message.',
            null,
            null
        )];
    }

    private function finding(
        string $severity,
        string $key,
        string $title,
        string $detail,
        string $remedy,
        ?string $url = null,
        ?string $urlLabel = null,
    ): Finding {
        return new Finding([
            'severity' => $severity,
            'key' => $key,
            'title' => $title,
            'detail' => $detail,
            'remedy' => $remedy,
            'url' => $url,
            'urlLabel' => $urlLabel,
        ]);
    }
}
