<?php

namespace justinholtweb\toss\console\controllers;

use Craft;
use craft\console\Controller;
use craft\helpers\Console;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\Plugin;
use yii\console\ExitCode;

/**
 * `craft toss/policies …`
 *
 * The commands exist so that a policy going out of date can fail a build rather than wait to be
 * noticed. `check` is the one to put in CI: it exits non-zero when what is published no longer
 * matches what the answers and the shipped clause library now say, which is the closest thing
 * there is to a test for "is our privacy policy still true".
 */
class PoliciesController extends Controller
{
    /** Only report drift; do not treat missing or unpublished policies as failures. */
    public bool $driftOnly = false;

    /** Publish a new version for every policy that has drifted. */
    public bool $publish = false;

    /** Mark republished versions as needing re-acceptance. */
    public bool $requireAcceptance = false;

    /** Restrict to one site handle. */
    public ?string $site = null;

    public function options($actionID): array
    {
        return match ($actionID) {
            'check' => array_merge(parent::options($actionID), ['driftOnly', 'site']),
            'refresh' => array_merge(parent::options($actionID), ['publish', 'requireAcceptance', 'site']),
            default => array_merge(parent::options($actionID), ['site']),
        };
    }

    /** List every policy, with its state. */
    public function actionIndex(): int
    {
        $plugin = Plugin::getInstance();
        $siteId = $this->siteId();
        $policies = $plugin->policies->all($siteId);

        if ($policies === []) {
            $this->stdout("No policies yet.\n", Console::FG_YELLOW);

            return ExitCode::OK;
        }

        foreach ($policies as $policy) {
            $state = match (true) {
                !$policy->publishedVersionId => ['draft', Console::FG_YELLOW],
                $policy->isStale() => ['out of date', Console::FG_RED],
                default => ['v' . $policy->versionNumber(), Console::FG_GREEN],
            };

            $this->stdout(str_pad($policy->handle, 26));
            $this->stdout(str_pad($state[0], 14), $state[1]);
            $this->stdout((string)($policy->getUrl() ?? '—') . "\n");
        }

        return ExitCode::OK;
    }

    /** Recompile every policy without publishing anything. */
    public function actionCompile(): int
    {
        $plugin = Plugin::getInstance();
        $count = 0;

        foreach ($plugin->policies->all($this->siteId()) as $policy) {
            $compilation = $plugin->policies->compileAndSave($policy);
            $count++;

            $this->stdout('  ' . $policy->handle);

            if ($compilation->warnings !== []) {
                $this->stdout(' — ' . count($compilation->warnings) . " warning(s)\n", Console::FG_YELLOW);
            } else {
                $this->stdout(" — ok\n", Console::FG_GREEN);
            }
        }

        $this->stdout("Recompiled {$count} policies.\n");

        return ExitCode::OK;
    }

    /**
     * Fail if any published policy has fallen behind what it would say now.
     *
     * The command to put in CI. It exits `ExitCode::DATAERR` rather than `UNSPECIFIED_ERROR` so
     * that a build script can tell a stale policy apart from the plugin having fallen over.
     */
    public function actionCheck(): int
    {
        $plugin = Plugin::getInstance();
        $siteId = $this->siteId();
        $problems = 0;

        foreach ($plugin->policies->all($siteId) as $policy) {
            if (!$policy->publishedVersionId) {
                if ($this->driftOnly) {
                    continue;
                }

                $this->stdout("  {$policy->handle}: never published\n", Console::FG_RED);
                $problems++;

                continue;
            }

            if (!$policy->isStale()) {
                continue;
            }

            $problems++;
            $this->stdout("  {$policy->handle}: out of date\n", Console::FG_RED);

            foreach ($plugin->policies->driftReasons($policy) as $reason) {
                $this->stdout("      {$reason}\n", Console::FG_GREY);
            }
        }

        if (!$this->driftOnly && $plugin->policies->findByType('privacy', $siteId) === null) {
            $this->stdout("  there is no privacy policy at all\n", Console::FG_RED);
            $problems++;
        }

        if ($problems === 0) {
            $this->stdout("Every policy is current.\n", Console::FG_GREEN);

            return ExitCode::OK;
        }

        $this->stdout("\n{$problems} problem(s).\n", Console::FG_RED);

        return ExitCode::DATAERR;
    }

    /** Recompile, and optionally republish, everything that has drifted. */
    public function actionRefresh(): int
    {
        $plugin = Plugin::getInstance();
        $stale = $plugin->policies->stale($this->siteId());

        if ($stale === []) {
            $this->stdout("Nothing has drifted.\n", Console::FG_GREEN);

            return ExitCode::OK;
        }

        foreach ($stale as $policy) {
            $this->stdout("  {$policy->handle}\n", Console::FG_YELLOW);

            foreach ($plugin->policies->driftReasons($policy) as $reason) {
                $this->stdout("      {$reason}\n", Console::FG_GREY);
            }

            if (!$this->publish) {
                $plugin->policies->compileAndSave($policy);

                continue;
            }

            $version = $plugin->policies->publish(
                $policy,
                'Republished from the console.',
                $this->requireAcceptance,
            );

            if ($version) {
                $this->stdout("      published v{$version->num}\n", Console::FG_GREEN);
            } else {
                $this->stdout("      could not publish: it compiles to nothing\n", Console::FG_RED);
            }
        }

        return ExitCode::OK;
    }

    /** Check the shipped clause library for structural problems. */
    public function actionValidateLibrary(): int
    {
        $problems = Plugin::getInstance()->library->problems();

        if ($problems === []) {
            $this->stdout("The library is sound.\n", Console::FG_GREEN);

            return ExitCode::OK;
        }

        foreach ($problems as $problem) {
            $this->stdout('  ' . $problem . "\n", Console::FG_RED);
        }

        return ExitCode::DATAERR;
    }

    private function siteId(): ?int
    {
        if ($this->site === null) {
            return null;
        }

        $site = Craft::$app->getSites()->getSiteByHandle($this->site);

        if (!$site) {
            $this->stderr("No site with handle “{$this->site}”.\n", Console::FG_RED);

            return null;
        }

        return $site->id;
    }
}
