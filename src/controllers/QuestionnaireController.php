<?php

namespace justinholtweb\toss\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\toss\Plugin;
use yii\web\Response;

/**
 * The questionnaire screen.
 *
 * Saving answers recompiles every policy but publishes none of them. That separation is the whole
 * point: an editor should be able to correct the company's address without a half-finished
 * sentence reaching a live privacy policy the moment they tab out of the field.
 */
class QuestionnaireController extends Controller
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
        $scope = $this->request->getParam('scope', 'global');

        $groups = [
            'business' => Craft::t('toss', 'Your business'),
            'contact' => Craft::t('toss', 'Contact'),
            'website' => Craft::t('toss', 'The site'),
            'data' => Craft::t('toss', 'What you collect'),
            'sharing' => Craft::t('toss', 'Who you share it with'),
            'rights' => Craft::t('toss', 'Rights and regimes'),
            'children' => Craft::t('toss', 'Children'),
            'security' => Craft::t('toss', 'Security'),
            'cookies' => Craft::t('toss', 'Cookies'),
            'commerce' => Craft::t('toss', 'Selling'),
            'terms' => Craft::t('toss', 'Terms'),
            'disclosures' => Craft::t('toss', 'Disclosures'),
            'dmca' => Craft::t('toss', 'DMCA'),
            'licence' => Craft::t('toss', 'Licence'),
        ];

        return $this->renderTemplate('toss/questionnaire/_index', [
            'plugin' => $plugin,
            'groups' => $groups,
            'questions' => $plugin->library->questionGroups(),
            'answers' => $plugin->questionnaire->answers($siteId),
            'overrides' => $scope === 'site' ? $plugin->questionnaire->stored($siteId) : [],
            'scope' => $scope,
            'siteId' => $siteId,
            'regimes' => $plugin->questionnaire->regimes($siteId),
            'allRegimes' => $plugin->library->regimes(),
            'missing' => $plugin->questionnaire->missingRequired($siteId),
            'completeness' => $plugin->questionnaire->completeness($siteId),
            'multiSite' => count(Craft::$app->getSites()->getAllSites()) > 1,
        ]);
    }

    public function actionSave(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_QUESTIONNAIRE);
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $scope = (string)$this->request->getBodyParam('scope', 'global');
        $siteId = $scope === 'site' ? $this->siteId() : null;

        $answers = (array)$this->request->getBodyParam('answers', []);

        // A checkbox group posts nothing at all when everything is unticked, so unticking the
        // last option would otherwise be indistinguishable from not touching the field, and the
        // answer would stick forever.
        foreach ((array)$this->request->getBodyParam('present', []) as $key) {
            $answers[$key] ??= [];
        }

        if (!$plugin->questionnaire->save($answers, $siteId)) {
            $this->setFailFlash(Craft::t('toss', 'Could not save your answers.'));

            return $this->redirectToPostedUrl();
        }

        $plugin->policies->onAnswersChanged($siteId);

        $this->setSuccessFlash(Craft::t('toss', 'Answers saved. Policies have been recompiled but not republished.'));

        return $this->redirectToPostedUrl();
    }

    private function siteId(): int
    {
        $handle = $this->request->getParam('site') ?? $this->request->getBodyParam('site');

        if ($handle) {
            $site = Craft::$app->getSites()->getSiteByHandle($handle);

            if ($site) {
                return $site->id;
            }
        }

        return Craft::$app->getSites()->getCurrentSite()->id;
    }
}
