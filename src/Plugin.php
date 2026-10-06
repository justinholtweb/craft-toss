<?php

namespace justinholtweb\toss;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterTemplateRootsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Elements;
use craft\services\UserPermissions;
use craft\web\Application as WebApplication;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use craft\web\View;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\kits\AgreementKit;
use justinholtweb\toss\models\Settings;
use justinholtweb\toss\services\Acceptance;
use justinholtweb\toss\services\Audit;
use justinholtweb\toss\services\Compiler;
use justinholtweb\toss\services\Consent;
use justinholtweb\toss\services\Kits;
use justinholtweb\toss\services\Library;
use justinholtweb\toss\services\Policies;
use justinholtweb\toss\services\Questionnaire;
use justinholtweb\toss\services\Renderer;
use justinholtweb\toss\twig\Extension;
use justinholtweb\toss\twig\TossVariable;
use yii\base\Event;
use yii\web\Response;

/**
 * Toss — terms of service and privacy policies for Craft CMS.
 *
 * Three verbs, and the plugin is three things.
 *
 * **Create.** Nobody should write a privacy policy. They should answer questions about their
 * business and have the policy follow, from a clause library that ships inside the plugin and is
 * stamped with a date. {@see Questionnaire}, {@see Library}, {@see Compiler}.
 *
 * **Maintain.** The compiler is pure, so what a policy *would* say now is computable, and the
 * difference between that and what it *does* say is drift — caused by an answer changing, a
 * vendor being added, or a `composer update` rewording a clause, and Toss can tell you which.
 * Publishing writes an immutable version. {@see Policies}.
 *
 * **Integrate.** Which is the part people actually install this kind of plugin for: footer links,
 * an update bar that expires on its own, a consent panel that genuinely holds vendor tags back,
 * FTC endorsement disclosures on the post rather than on a page nobody opens, and an agreement
 * checkbox that leaves a record of who accepted which version. {@see Kits}, {@see Consent},
 * {@see Acceptance}.
 *
 * The EU/German equivalent is a separate plugin, `craft-jack`. They share no code and no
 * audience: a document written to satisfy the DSGVO and one written to satisfy the CPRA are not
 * translations of each other.
 *
 * @property-read Library $library
 * @property-read Questionnaire $questionnaire
 * @property-read Compiler $compiler
 * @property-read Policies $policies
 * @property-read Acceptance $acceptance
 * @property-read Consent $consent
 * @property-read Kits $kits
 * @property-read Audit $audit
 * @property-read Renderer $renderer
 * @property-read Settings $settings
 *
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public const EDITION_LITE = 'lite';
    public const EDITION_PRO = 'pro';

    public const PERMISSION_VIEW = 'toss:viewPolicies';
    public const PERMISSION_MANAGE = 'toss:managePolicies';
    public const PERMISSION_PUBLISH = 'toss:publishPolicies';
    public const PERMISSION_QUESTIONNAIRE = 'toss:manageQuestionnaire';
    public const PERMISSION_CONSENT = 'toss:manageConsent';
    public const PERMISSION_ACCEPTANCES = 'toss:viewAcceptances';

    public const LOG_CATEGORY = 'toss';

    public string $schemaVersion = '1.0.0';
    public bool $hasCpSection = true;
    public bool $hasCpSettings = true;

    public static function editions(): array
    {
        return [self::EDITION_LITE, self::EDITION_PRO];
    }

    public static function config(): array
    {
        return [
            'components' => [
                'library' => Library::class,
                'questionnaire' => Questionnaire::class,
                'compiler' => Compiler::class,
                'policies' => Policies::class,
                'acceptance' => Acceptance::class,
                'consent' => Consent::class,
                'kits' => Kits::class,
                'audit' => Audit::class,
                'renderer' => Renderer::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        $this->registerElementTypes();
        $this->registerPermissions();
        $this->registerCpRoutes();
        $this->registerTwig();
        $this->registerTemplateRoots();
        $this->registerFrontEnd();
    }

    /** Every edition check goes through here, so there is one place to get it wrong. */
    public function isPro(): bool
    {
        return $this->is(self::EDITION_PRO, '>=');
    }

    /**
     * Whether a policy type may be created in the current edition.
     *
     * Editions gate *creating and editing*. They never gate rendering: a privacy policy that 404s
     * because a licence lapsed is worse than anything the licence protects, and a consent kit
     * that stopped gating on expiry would fire every vendor tag on a site that had promised in
     * writing not to.
     */
    public function canCreateType(string $policyType): bool
    {
        return $this->isPro() || in_array($policyType, $this->library->liteTypes(), true);
    }

    /**
     * Save a change to the plugin's settings without risking the rest of them.
     *
     * Always writes the **whole** attribute set. A partial `savePluginSettings()` looks safe —
     * Craft merges it into the live model — but the write goes through project config, and a
     * settings model reloaded from a config change that has not been applied yet loses whatever
     * the previous partial save had put there. The symptom is a setting that saves, reads back
     * correctly, and is empty on the next request.
     */
    public function saveSettings(array $changes): bool
    {
        $settings = array_merge($this->getSettings()->toArray(), $changes);

        return Craft::$app->getPlugins()->savePluginSettings($this, $settings);
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = Craft::t('toss', 'Toss');

        // Each item only for someone its screen would let in — a link that answers 403 is worse
        // than no link.
        $user = Craft::$app->getUser();
        $item['subnav'] = [];

        if ($user->checkPermission(self::PERMISSION_VIEW)) {
            $item['subnav'] += [
                'policies' => ['label' => Craft::t('toss', 'Policies'), 'url' => 'toss/policies'],
                'questionnaire' => ['label' => Craft::t('toss', 'Questionnaire'), 'url' => 'toss/questionnaire'],
                'kits' => ['label' => Craft::t('toss', 'Kits'), 'url' => 'toss/kits'],
                'scripts' => ['label' => Craft::t('toss', 'Scripts'), 'url' => 'toss/scripts'],
            ];
        }

        if ($user->checkPermission(self::PERMISSION_ACCEPTANCES)) {
            $item['subnav']['acceptances'] = ['label' => Craft::t('toss', 'Acceptances'), 'url' => 'toss/acceptances'];
        }

        if ($user->checkPermission(self::PERMISSION_VIEW)) {
            $item['subnav']['audit'] = ['label' => Craft::t('toss', 'Audit'), 'url' => 'toss/audit'];
        }

        if (Craft::$app->getUser()->getIsAdmin()) {
            $item['subnav']['settings'] = [
                'label' => Craft::t('toss', 'Settings'),
                'url' => 'settings/plugins/toss',
            ];
        }

        // A missing privacy policy is worth interrupting somebody about, and the badge is the
        // only place they will see it without going looking — which is the failure mode the
        // whole plugin exists for.
        try {
            $problems = $this->audit->problemCount();

            if ($problems > 0) {
                $item['badgeCount'] = $problems;
            }
        } catch (\Throwable) {
            // Before install, or mid-migration. A nav item is not worth an exception.
        }

        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('toss/settings', [
            'settings' => $this->getSettings(),
            'plugin' => $this,
        ]);
    }

    public function afterSaveSettings(): void
    {
        parent::afterSaveSettings();

        // Kit settings reach the compiler — the cookie policy's "reopen the panel" sentence only
        // exists when the consent kit does.
        $this->policies->onAnswersChanged();
    }

    // -------------------------------------------------------------------------------------

    private function registerElementTypes(): void
    {
        Event::on(Elements::class, Elements::EVENT_REGISTER_ELEMENT_TYPES, static function(RegisterComponentTypesEvent $event) {
            $event->types[] = Policy::class;
        });
    }

    private function registerPermissions(): void
    {
        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, static function(RegisterUserPermissionsEvent $event) {
            $event->permissions[] = [
                'heading' => Craft::t('toss', 'Toss'),
                'permissions' => [
                    self::PERMISSION_VIEW => [
                        'label' => Craft::t('toss', 'View policies'),
                        'nested' => [
                            self::PERMISSION_MANAGE => ['label' => Craft::t('toss', 'Create and edit policies')],
                            // Publishing is separated from editing on purpose: editing a legal
                            // text and being the person who signs it off are different jobs in
                            // most organisations that have both.
                            self::PERMISSION_PUBLISH => ['label' => Craft::t('toss', 'Publish policies')],
                            self::PERMISSION_QUESTIONNAIRE => ['label' => Craft::t('toss', 'Answer the questionnaire')],
                            self::PERMISSION_CONSENT => ['label' => Craft::t('toss', 'Manage cookie scripts and kits')],
                            self::PERMISSION_ACCEPTANCES => ['label' => Craft::t('toss', 'View and export acceptances')],
                        ],
                    ],
                ],
            ];
        });
    }

    private function registerCpRoutes(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, static function(RegisterUrlRulesEvent $event) {
            $event->rules = array_merge($event->rules, [
                'toss' => 'toss/policies/index',
                'toss/policies' => 'toss/policies/index',
                'toss/policies/new' => 'toss/policies/new',
                'toss/policies/<policyId:\d+>' => 'toss/policies/edit',
                'toss/policies/<policyId:\d+>/versions' => 'toss/policies/versions',
                'toss/policies/<policyId:\d+>/diff' => 'toss/policies/diff',
                'toss/questionnaire' => 'toss/questionnaire/index',
                'toss/kits' => 'toss/kits/index',
                'toss/kits/<handle:[\w\-]+>' => 'toss/kits/edit',
                'toss/scripts' => 'toss/scripts/index',
                'toss/scripts/new' => 'toss/scripts/edit',
                'toss/scripts/<scriptId:\d+>' => 'toss/scripts/edit',
                'toss/acceptances' => 'toss/acceptances/index',
                'toss/acceptances/<policyId:\d+>' => 'toss/acceptances/policy',
                'toss/audit' => 'toss/audit/index',
            ]);
        });
    }

    /**
     * Make the plugin's templates reachable from a site request.
     *
     * Craft registers a plugin's templates as a *control panel* root automatically and does not
     * do the same for the front end, so `Policy::route()` pointing at `toss/_render/policy` would
     * resolve in the CP and 404 on the site — which is every published policy.
     */
    private function registerTemplateRoots(): void
    {
        Event::on(View::class, View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS, static function(RegisterTemplateRootsEvent $event) {
            $event->roots['toss'] = __DIR__ . '/templates';
        });
    }

    private function registerTwig(): void
    {
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, static function(Event $event) {
            /** @var CraftVariable $variable */
            $variable = $event->sender;
            $variable->set('toss', TossVariable::class);
        });

        Craft::$app->getView()->registerTwigExtension(new Extension());
    }

    /**
     * Front-end wiring: kit injection, and recording what a successful request agreed to.
     *
     * Injection is done against the finished response rather than through the view's `head()` and
     * `endBody()` hooks. A template is not obliged to call either, and a consent banner that
     * silently fails to appear on the one template that forgot is worse than no banner at all.
     */
    private function registerFrontEnd(): void
    {
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            return;
        }

        Event::on(Response::class, Response::EVENT_AFTER_PREPARE, function(Event $event) {
            /** @var Response $response */
            $response = $event->sender;

            if (!$this->shouldInject($response)) {
                return;
            }

            try {
                // `content`, not `data`. `EVENT_AFTER_PREPARE` fires at the *end* of `prepare()`,
                // by which point Yii has already turned `data` into the string it will send —
                // writing back to `data` at this point changes nothing at all.
                $response->content = $this->kits->inject((string)$response->content);
            } catch (\Throwable $e) {
                Craft::error('Toss failed to inject kit markup: ' . $e->getMessage(), self::LOG_CATEGORY);
            }
        });

        Event::on(WebApplication::class, WebApplication::EVENT_AFTER_REQUEST, function() {
            $request = Craft::$app->getRequest();

            if ($request->getIsCpRequest() || !$request->getIsPost()) {
                return;
            }

            $agreement = $this->kits->get('agreement');

            if (!$agreement instanceof AgreementKit || !$agreement->isEnabled()) {
                return;
            }

            // Only on a redirect. Craft redirects a successful POST and re-renders a failed one,
            // so this records an agreement exactly when the thing it was part of succeeded — a
            // registration that failed validation leaves no record, because nobody registered.
            $response = Craft::$app->getResponse();

            if (!$response->getIsRedirection()) {
                return;
            }

            try {
                $agreement->recordPosted();
            } catch (\Throwable $e) {
                Craft::error('Toss failed to record an acceptance: ' . $e->getMessage(), self::LOG_CATEGORY);
            }
        });
    }

    private function shouldInject(Response $response): bool
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsCpRequest() || $request->getIsConsoleRequest() || $request->getIsAjax()) {
            return false;
        }

        if (!$this->getSettings()->autoInject || $response->getIsRedirection()) {
            return false;
        }

        if (!is_string($response->content) || $response->content === '') {
            return false;
        }

        // Deny-list, not allow-list. Craft renders a front-end template under its own `template`
        // response format, which is neither `html` nor `raw` — allow-listing those two silently
        // skips every page the plugin actually cares about.
        if (in_array($response->format, [Response::FORMAT_JSON, Response::FORMAT_JSONP, Response::FORMAT_XML], true)) {
            return false;
        }

        // A raw response can be anything — a sitemap, a JSON feed, an SVG. Only touch it if the
        // headers say HTML. `Kits::inject()` sniffs the body as a second line of defence.
        $contentType = $response->getHeaders()->get('content-type');

        return $contentType === null || str_contains(strtolower($contentType), 'html');
    }
}
