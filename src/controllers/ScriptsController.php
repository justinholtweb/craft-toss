<?php

namespace justinholtweb\toss\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\toss\models\ScriptEntry;
use justinholtweb\toss\Plugin;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The vendor script inventory.
 *
 * This is the screen that makes the cookie policy true: every row here appears in the generated
 * cookie table and is gated by the category it is filed under. Adding Google Analytics by hand to
 * a template instead means the policy does not mention it and consent does not hold it back —
 * which the audit says out loud rather than leaving to be discovered.
 */
class ScriptsController extends Controller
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

        return $this->renderTemplate('toss/scripts/_index', [
            'plugin' => $plugin,
            'scripts' => $plugin->consent->allScripts(),
            'presets' => $plugin->library->scriptPresets(),
            'installed' => array_map(static fn($s) => $s->key, $plugin->consent->allScripts()),
        ]);
    }

    public function actionEdit(?int $scriptId = null): Response
    {
        $plugin = Plugin::getInstance();

        $script = $scriptId ? $plugin->consent->script($scriptId) : new ScriptEntry(['custom' => true, 'category' => 'marketing']);

        if (!$script) {
            throw new NotFoundHttpException('Script not found.');
        }

        return $this->renderTemplate('toss/scripts/_edit', [
            'plugin' => $plugin,
            'script' => $script,
            'preset' => $plugin->library->scriptPreset($script->key),
            'categories' => $plugin->getSettings()->consentCategories,
            'sites' => Craft::$app->getSites()->getAllSites(),
        ]);
    }

    public function actionSave(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_CONSENT);
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $scriptId = (int)$this->request->getBodyParam('scriptId');
        $script = $scriptId ? $plugin->consent->script($scriptId) : new ScriptEntry(['custom' => true]);

        if (!$script) {
            throw new NotFoundHttpException('Script not found.');
        }

        $script->name = (string)$this->request->getBodyParam('name', $script->name);
        $script->category = (string)$this->request->getBodyParam('category', $script->category);
        $script->placement = (string)$this->request->getBodyParam('placement', $script->placement);
        $script->purpose = (string)$this->request->getBodyParam('purpose', $script->purpose);
        $script->privacyUrl = (string)$this->request->getBodyParam('privacyUrl', $script->privacyUrl);
        $script->enabled = (bool)$this->request->getBodyParam('enabled', true);
        $script->sortOrder = (int)$this->request->getBodyParam('sortOrder', $script->sortOrder);

        $siteId = $this->request->getBodyParam('siteId');
        $script->siteId = $siteId === '' || $siteId === null ? null : (int)$siteId;

        $cookies = $this->request->getBodyParam('cookies', '');
        $script->cookies = is_array($cookies)
            ? array_values(array_filter(array_map('trim', $cookies)))
            : array_values(array_filter(array_map('trim', explode(',', (string)$cookies))));

        $params = (array)$this->request->getBodyParam('params', []);
        $script->params = array_map(static fn($v) => is_scalar($v) ? trim((string)$v) : '', $params);

        // A custom row owns its code. A preset row does not: its body comes from the library, so
        // that a vendor changing their snippet is a `composer update` rather than fifty support
        // emails.
        if ($script->custom || !$script->key) {
            $code = (string)$this->request->getBodyParam('code', $script->code);

            // Custom code is raw markup and script on every page of the site, which is admin-level
            // trust: it runs in an admin's session as readily as a visitor's. "Manage cookie scripts"
            // covers the presets, and the cookies, categories and placement of a custom row, but
            // not its code. Until 5.0.1 it covered the code too.
            if ($code !== $script->code) {
                $this->requireAdmin(false);
            }

            $script->code = $code;
            $script->key = $script->key ?: 'custom-' . Craft::$app->getSecurity()->generateRandomString(8);
        }

        if (!$plugin->consent->saveScript($script)) {
            $this->setFailFlash($script->getFirstErrors() !== []
                ? implode(' ', $script->getFirstErrors())
                : Craft::t('toss', 'Could not save the script.'));

            return $this->redirectToPostedUrl();
        }

        $this->setSuccessFlash(Craft::t('toss', 'Script saved. Everybody will be asked for consent again.'));

        return $this->redirectToPostedUrl();
    }

    public function actionAddPreset(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_CONSENT);
        $this->requirePostRequest();

        $plugin = Plugin::getInstance();
        $key = (string)$this->request->getRequiredBodyParam('preset');

        $entry = $plugin->consent->addPreset($key, (array)$this->request->getBodyParam('params', []));

        if (!$entry) {
            $this->setFailFlash(Craft::t('toss', 'No such preset.'));

            return $this->redirectToPostedUrl();
        }

        $this->setSuccessFlash(Craft::t('toss', '{name} added. Fill in its settings.', ['name' => $entry->name]));

        return $this->redirect('toss/scripts/' . $entry->id);
    }

    public function actionDelete(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_CONSENT);
        $this->requirePostRequest();

        $id = (int)$this->request->getRequiredBodyParam('scriptId');
        Plugin::getInstance()->consent->deleteScript($id);

        $this->setSuccessFlash(Craft::t('toss', 'Script removed.'));

        return $this->redirect('toss/scripts');
    }

    public function actionBumpRevision(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_CONSENT);
        $this->requirePostRequest();

        Plugin::getInstance()->consent->bumpRevision();

        $this->setSuccessFlash(Craft::t('toss', 'Everybody will be asked for consent again.'));

        return $this->redirectToPostedUrl();
    }
}
