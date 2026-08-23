<?php

namespace justinholtweb\toss\controllers;

use craft\web\Controller;
use justinholtweb\toss\kits\AgreementKit;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\services\Acceptance;
use yii\web\BadRequestHttpException;
use yii\web\Response;

/**
 * Recording an acceptance from JavaScript.
 *
 * For the re-acceptance prompt, and for forms that return JSON rather than redirecting — the case
 * the automatic recording in {@see AgreementKit} cannot see, because there is no redirect to take
 * as the signal that the thing being agreed to actually succeeded.
 *
 * The posted value is the same signed `policyId:versionId` pair the checkbox carries. Without the
 * signature this endpoint would let anybody record an acceptance of anything, and a record you
 * cannot trust is worse than none — it will be produced in a dispute as though it meant something.
 */
class AcceptanceController extends Controller
{
    public array|int|bool $allowAnonymous = true;

    public function actionRecord(): Response
    {
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $plugin = Plugin::getInstance();
        $kit = $plugin->kits->get(AgreementKit::handle());

        if (!$kit instanceof AgreementKit || !$kit->isEnabled()) {
            throw new BadRequestHttpException('The agreement kit is not enabled.');
        }

        $posted = $this->request->getBodyParam('accept', []);

        if (!is_array($posted)) {
            $posted = [$posted];
        }

        $recorded = 0;

        foreach ($posted as $signed) {
            $pair = is_string($signed) ? $kit->verify($signed) : null;

            if ($pair === null) {
                continue;
            }

            [$policyId, $versionId] = $pair;
            $policy = \Craft::$app->getElements()->getElementById($policyId, \justinholtweb\toss\elements\Policy::class);

            if (!$policy) {
                continue;
            }

            if ($plugin->acceptance->recordVersion($policy, $versionId, Acceptance::CONTEXT_PROMPT, $this->request->getReferrer())) {
                $recorded++;
            }
        }

        if ($recorded === 0) {
            throw new BadRequestHttpException('Nothing valid to accept.');
        }

        return $this->asJson(['success' => true, 'recorded' => $recorded]);
    }
}
