<?php

namespace justinholtweb\toss\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\Plugin;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The acceptance record.
 *
 * Read-only, deliberately. There is no edit action and no delete action for an individual row:
 * an audit trail somebody can quietly alter is not an audit trail, and the one legitimate reason
 * to remove rows — a retention period — is a setting with a console command behind it.
 */
class AcceptancesController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requirePermission(Plugin::PERMISSION_ACCEPTANCES);

        return true;
    }

    public function actionIndex(): Response
    {
        $plugin = Plugin::getInstance();
        $policies = $plugin->policies->all();

        $rows = [];

        foreach ($policies as $policy) {
            $rows[] = [
                'policy' => $policy,
                'summary' => $plugin->policies->acceptanceSummary($policy),
            ];
        }

        return $this->renderTemplate('toss/acceptances/_index', [
            'plugin' => $plugin,
            'rows' => $rows,
        ]);
    }

    public function actionPolicy(int $policyId): Response
    {
        $plugin = Plugin::getInstance();
        $policy = $this->policy($policyId);

        $page = max(1, (int)$this->request->getParam('page', 1));
        $perPage = 50;

        return $this->renderTemplate('toss/acceptances/_policy', [
            'plugin' => $plugin,
            'policy' => $policy,
            'records' => $plugin->acceptance->forPolicy($policy, null, $perPage, ($page - 1) * $perPage),
            'total' => $plugin->acceptance->countForPolicy($policy),
            'page' => $page,
            'perPage' => $perPage,
            'summary' => $plugin->policies->acceptanceSummary($policy),
            'versions' => $plugin->policies->versions($policy, 50),
        ]);
    }

    /** The export a lawyer eventually asks for, as a CSV rather than a screenshot. */
    public function actionExport(int $policyId): Response
    {
        $plugin = Plugin::getInstance();
        $policy = $this->policy($policyId);

        $handle = fopen('php://temp', 'r+');

        foreach ($plugin->acceptance->export($policy) as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $csv = (string)stream_get_contents($handle);
        fclose($handle);

        return $this->response->sendContentAsFile(
            $csv,
            sprintf('toss-acceptances-%s-%s.csv', $policy->handle, date('Y-m-d')),
            ['mimeType' => 'text/csv']
        );
    }

    private function policy(int $policyId): Policy
    {
        $policy = Craft::$app->getElements()->getElementById($policyId, Policy::class);

        if (!$policy instanceof Policy) {
            throw new NotFoundHttpException('Policy not found.');
        }

        return $policy;
    }
}
