<?php

namespace justinholtweb\toss\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\toss\Plugin;
use yii\web\Response;

/**
 * The front-end consent endpoint.
 *
 * CSRF validation stays **on** for the write. The read-only token endpoint exists so that a page
 * served from a static cache — where the rendered token is stale or absent — can fetch a fresh
 * one and retry, rather than the site quietly losing every consent decision made by a cached
 * visitor. Handing out a CSRF token to whoever asks is not a weakness: it is exactly what
 * rendering a form does, and the token is still bound to the session.
 */
class ConsentController extends Controller
{
    public array|int|bool $allowAnonymous = true;

    public function beforeAction($action): bool
    {
        if ($action->id === 'token' || $action->id === 'state') {
            $this->enableCsrfValidation = false;
        }

        return parent::beforeAction($action);
    }

    public function actionSave(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $categories = $this->request->getBodyParam('categories', []);

        if (!is_array($categories)) {
            $categories = array_filter(array_map('trim', explode(',', (string)$categories)));
        }

        $state = Plugin::getInstance()->consent->record($categories, 'banner');

        return $this->asJson([
            'success' => true,
            'granted' => $state->granted,
            'revision' => $state->revision,
        ]);
    }

    public function actionState(): Response
    {
        $this->requireAcceptsJson();

        $plugin = Plugin::getInstance();
        $state = $plugin->consent->state();

        // One visitor's answer. Nothing between here and the browser may keep it for another.
        $headers = $this->response->getHeaders();
        $headers->set('Cache-Control', 'no-store, private');
        $headers->set('Vary', 'Cookie');

        return $this->asJson([
            'granted' => $state->granted,
            'decided' => $state->decided,
            'revision' => $state->revision,
            'needsAsking' => $state->needsAsking($plugin->consent->currentRevision()),
        ]);
    }

    public function actionToken(): Response
    {
        $this->requireAcceptsJson();

        $request = Craft::$app->getRequest();

        return $this->asJson([
            'name' => $request->csrfParam,
            'token' => $request->getCsrfToken(),
        ]);
    }
}
