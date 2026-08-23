<?php

namespace justinholtweb\toss\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\toss\Plugin;
use yii\web\Response;

/** The audit screen: what is wrong, worst first, with what to do about it. */
class AuditController extends Controller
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
        $siteId = Craft::$app->getSites()->getCurrentSite()->id;

        return $this->renderTemplate('toss/audit/_index', [
            'plugin' => $plugin,
            'findings' => $plugin->audit->findings($siteId),
            'regimes' => $plugin->questionnaire->regimes($siteId),
            'allRegimes' => $plugin->library->regimes(),
            'libraryVersion' => $plugin->library->version(),
        ]);
    }
}
