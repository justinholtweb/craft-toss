<?php

namespace justinholtweb\toss\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\toss\Plugin;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The kits screen.
 *
 * Kit settings live inside the plugin's own settings — and therefore in project config — because
 * they are configuration, not content: which policies appear in the footer is something a deploy
 * should carry, not something that has to be re-set on production.
 */
class KitsController extends Controller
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

        return $this->renderTemplate('toss/kits/_index', [
            'plugin' => $plugin,
            'kits' => $plugin->kits->all(),
        ]);
    }

    public function actionEdit(string $handle): Response
    {
        $plugin = Plugin::getInstance();
        $kit = $plugin->kits->get($handle);

        if (!$kit) {
            throw new NotFoundHttpException('Kit not found.');
        }

        return $this->renderTemplate('toss/kits/_edit', [
            'plugin' => $plugin,
            'kit' => $kit,
            'handle' => $handle,
            'policies' => $plugin->policies->all(),
            'sections' => Craft::$app->getEntries()->getAllSections(),
        ]);
    }

    public function actionSave(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_CONSENT);
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $handle = (string)$this->request->getRequiredBodyParam('handle');
        $kit = $plugin->kits->get($handle);

        if (!$kit) {
            throw new NotFoundHttpException('Kit not found.');
        }

        $settings = $plugin->getSettings();
        $kits = is_array($settings->kits) ? $settings->kits : [];

        $posted = (array)$this->request->getBodyParam('settings', []);
        $posted['enabled'] = (bool)$this->request->getBodyParam('enabled');

        // Merged over the defaults rather than stored wholesale, so a kit that gains a setting in
        // a later release does not read as "off" on every site that saved it before.
        $kits[$handle] = array_merge($kit::defaults(), $posted);

        if (!$plugin->saveSettings(['kits' => $kits])) {
            $this->setFailFlash(Craft::t('toss', 'Could not save the kit.'));

            return $this->redirectToPostedUrl();
        }

        $this->setSuccessFlash(Craft::t('toss', 'Kit saved.'));

        return $this->redirectToPostedUrl();
    }

    public function actionToggle(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_CONSENT);
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $handle = (string)$this->request->getRequiredBodyParam('handle');
        $kit = $plugin->kits->get($handle);

        if (!$kit) {
            throw new NotFoundHttpException('Kit not found.');
        }

        if ($kit::isPro() && !$plugin->isPro()) {
            $this->setFailFlash(Craft::t('toss', 'That kit needs Toss Pro.'));

            return $this->redirectToPostedUrl();
        }

        $settings = $plugin->getSettings();
        $kits = is_array($settings->kits) ? $settings->kits : [];
        $kits[$handle] = array_merge($kit::defaults(), $kits[$handle] ?? [], [
            'enabled' => !$kit->isEnabled(),
        ]);

        $plugin->saveSettings(['kits' => $kits]);

        return $this->redirectToPostedUrl();
    }
}
