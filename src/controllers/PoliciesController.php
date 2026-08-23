<?php

namespace justinholtweb\toss\controllers;

use Craft;
use craft\helpers\Json;
use craft\web\Controller;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\Plugin;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Policies: list, create, edit, compile, publish, versions, diff.
 *
 * Publishing sits behind its own permission and its own button. Editing a legal text and being
 * the person who signs it off are different jobs in most organisations that have both, and
 * collapsing them into one Save is how a draft reaches a live URL.
 */
class PoliciesController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requirePermission(Plugin::PERMISSION_VIEW);

        return true;
    }

    public function actionIndex(): Response
    {
        $plugin = Plugin::getInstance();
        $siteId = $this->siteId();

        return $this->renderTemplate('toss/policies/_index', [
            'plugin' => $plugin,
            'policies' => $plugin->policies->all($siteId),
            'suggested' => $plugin->policies->suggestedTypes($siteId),
            'types' => $plugin->library->types(),
            'siteId' => $siteId,
            'completeness' => $plugin->questionnaire->completeness($siteId),
        ]);
    }

    public function actionNew(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_MANAGE);
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $type = (string)$this->request->getRequiredBodyParam('policyType');

        if (!$plugin->canCreateType($type)) {
            throw new ForbiddenHttpException(Craft::t('toss', 'A {name} needs Toss Pro.', [
                'name' => $plugin->library->typeName($type),
            ]));
        }

        $policy = $plugin->policies->create($type, $this->siteId());

        if (!$policy) {
            $this->setFailFlash(Craft::t('toss', 'Could not create that policy.'));

            return $this->redirectToPostedUrl();
        }

        $this->setSuccessFlash(Craft::t('toss', 'Policy created. Check the text before publishing it.'));

        return $this->redirect($policy->getCpEditUrl());
    }

    public function actionEdit(?int $policyId = null): Response
    {
        $plugin = Plugin::getInstance();
        $policy = $this->policy($policyId);

        return $this->renderTemplate('toss/policies/_edit', [
            'plugin' => $plugin,
            'policy' => $policy,
            'compilation' => $plugin->compiler->compile($policy, $policy->siteId),
            'clauses' => $plugin->library->clausesFor($policy->policyType),
            'versions' => $plugin->policies->versions($policy, 10),
            'current' => $plugin->policies->currentVersion($policy),
            'driftReasons' => $policy->isStale() ? $plugin->policies->driftReasons($policy) : [],
            'acceptance' => $plugin->policies->acceptanceSummary($policy),
        ]);
    }

    public function actionSave(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_MANAGE);
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $policy = $this->policy((int)$this->request->getRequiredBodyParam('policyId'));

        $policy->title = (string)$this->request->getBodyParam('title', $policy->title);
        $policy->slug = (string)$this->request->getBodyParam('slug', $policy->slug);
        $policy->overrides = $this->cleanOverrides((array)$this->request->getBodyParam('overrides', []));
        $policy->customSections = $this->cleanCustom((array)$this->request->getBodyParam('customSections', []));

        if (!Craft::$app->getElements()->saveElement($policy)) {
            $this->setFailFlash(Craft::t('toss', 'Could not save the policy.'));
            Craft::$app->getUrlManager()->setRouteParams(['policy' => $policy]);

            return $this->redirectToPostedUrl();
        }

        $plugin->policies->compileAndSave($policy);

        $this->setSuccessFlash(Craft::t('toss', 'Policy saved. It is not live until you publish it.'));

        return $this->redirectToPostedUrl($policy);
    }

    public function actionPublish(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_PUBLISH);
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $policy = $this->policy((int)$this->request->getRequiredBodyParam('policyId'));

        $version = $plugin->policies->publish(
            $policy,
            $this->request->getBodyParam('note') ?: null,
            (bool)$this->request->getBodyParam('requiresAcceptance'),
            $this->request->getBodyParam('summary') ?: null,
        );

        if (!$version) {
            $this->setFailFlash(Craft::t('toss', 'That policy compiles to nothing, so there is nothing to publish. Answer the questions it depends on first.'));

            return $this->redirectToPostedUrl($policy);
        }

        $this->setSuccessFlash(Craft::t('toss', 'Published version {num}.', ['num' => $version->num]));

        return $this->redirectToPostedUrl($policy);
    }

    public function actionCompile(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_MANAGE);
        $this->requirePostRequest();

        $policy = $this->policy((int)$this->request->getRequiredBodyParam('policyId'));
        Plugin::getInstance()->policies->compileAndSave($policy);

        $this->setSuccessFlash(Craft::t('toss', 'Recompiled.'));

        return $this->redirectToPostedUrl($policy);
    }

    public function actionVersions(?int $policyId = null): Response
    {
        $plugin = Plugin::getInstance();
        $policy = $this->policy($policyId);

        return $this->renderTemplate('toss/policies/_versions', [
            'plugin' => $plugin,
            'policy' => $policy,
            'versions' => $plugin->policies->versions($policy, 200),
        ]);
    }

    /**
     * The diff between two versions.
     *
     * Defaults to "the published version against what would compile now", because that is the
     * question anybody arriving here is actually asking.
     */
    public function actionDiff(?int $policyId = null): Response
    {
        $plugin = Plugin::getInstance();
        $policy = $this->policy($policyId);

        $fromId = $this->request->getParam('from');
        $toId = $this->request->getParam('to');

        $from = $fromId ? $plugin->policies->version((int)$fromId) : $plugin->policies->currentVersion($policy);
        $to = $toId ? $plugin->policies->version((int)$toId) : null;

        if ($to === null) {
            $fresh = $plugin->compiler->compile($policy, $policy->siteId);
            $to = new \justinholtweb\toss\records\VersionRecord([
                'num' => 0,
                'plainText' => $fresh->plainText,
                'html' => $fresh->html,
            ]);
        }

        return $this->renderTemplate('toss/policies/_diff', [
            'plugin' => $plugin,
            'policy' => $policy,
            'from' => $from,
            'to' => $to,
            'rows' => $plugin->policies->diff($from, $to),
            'versions' => $plugin->policies->versions($policy, 200),
            'reasons' => $plugin->policies->driftReasons($policy),
        ]);
    }

    public function actionDelete(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_MANAGE);
        $this->requirePostRequest();

        $policy = $this->policy((int)$this->request->getRequiredBodyParam('policyId'));
        Craft::$app->getElements()->deleteElement($policy);

        $this->setSuccessFlash(Craft::t('toss', 'Policy deleted.'));

        return $this->redirect('toss/policies');
    }

    // ---------------------------------------------------------------------------------------

    private function policy(?int $policyId): Policy
    {
        if (!$policyId) {
            throw new NotFoundHttpException('Policy not found.');
        }

        $policy = Craft::$app->getElements()->getElementById($policyId, Policy::class, $this->siteId());

        if (!$policy instanceof Policy) {
            throw new NotFoundHttpException('Policy not found.');
        }

        return $policy;
    }

    private function siteId(): int
    {
        $handle = $this->request->getParam('site');

        if ($handle) {
            $site = Craft::$app->getSites()->getSiteByHandle($handle);

            if ($site) {
                return $site->id;
            }
        }

        return Craft::$app->getSites()->getCurrentSite()->id;
    }

    /** Drop overrides that say nothing, so an untouched form does not stamp every clause. */
    private function cleanOverrides(array $posted): array
    {
        $clean = [];

        foreach ($posted as $key => $override) {
            $disabled = !empty($override['disabled']);
            $heading = trim((string)($override['heading'] ?? ''));
            $body = trim((string)($override['body'] ?? ''));

            if (!$disabled && $heading === '' && $body === '') {
                continue;
            }

            $clean[$key] = array_filter([
                'disabled' => $disabled,
                'heading' => $heading,
                'body' => $body,
            ], static fn($v) => $v !== '' && $v !== false);
        }

        ksort($clean);

        return $clean;
    }

    private function cleanCustom(array $posted): array
    {
        $clean = [];

        foreach ($posted as $section) {
            $heading = trim((string)($section['heading'] ?? ''));
            $body = trim((string)($section['body'] ?? ''));

            if ($heading === '' && $body === '') {
                continue;
            }

            $clean[] = ['heading' => $heading, 'body' => $body];
        }

        return $clean;
    }
}
