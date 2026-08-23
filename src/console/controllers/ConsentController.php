<?php

namespace justinholtweb\toss\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use justinholtweb\toss\Plugin;
use yii\console\ExitCode;

/** `craft toss/consent …` — housekeeping for consent and acceptance records. */
class ConsentController extends Controller
{
    /** Prune consent rows past the retention period. */
    public function actionPrune(): int
    {
        $deleted = Plugin::getInstance()->consent->prune();

        $this->stdout("Deleted {$deleted} consent record(s).\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    /**
     * Prune acceptance rows past the retention period.
     *
     * Does nothing unless a retention period has been set on purpose. The default is to keep them
     * forever, because an acceptance record exists to be produced years later and a schedule that
     * quietly deletes it defeats the reason for collecting it.
     */
    public function actionPruneAcceptances(): int
    {
        $days = (int)Plugin::getInstance()->getSettings()->acceptanceRetentionDays;

        if ($days <= 0) {
            $this->stdout("No retention period is set, so nothing was deleted.\n", Console::FG_YELLOW);

            return ExitCode::OK;
        }

        $deleted = Plugin::getInstance()->acceptance->prune();

        $this->stdout("Deleted {$deleted} acceptance record(s) older than {$days} days.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    /** Ask every visitor for consent again. */
    public function actionBump(): int
    {
        $plugin = Plugin::getInstance();
        $plugin->consent->bumpRevision();

        $this->stdout("Consent revision is now {$plugin->consent->currentRevision()}.\n", Console::FG_GREEN);

        return ExitCode::OK;
    }

    /** Show the current script inventory and which category gates each tag. */
    public function actionScripts(): int
    {
        $plugin = Plugin::getInstance();
        $scripts = $plugin->consent->allScripts();

        if ($scripts === []) {
            $this->stdout("Nothing in the inventory.\n", Console::FG_YELLOW);

            return ExitCode::OK;
        }

        foreach ($scripts as $script) {
            $this->stdout(str_pad($script->key, 22));
            $this->stdout(str_pad($script->category, 14), $script->isNecessary() ? Console::FG_GREY : Console::FG_CYAN);
            $this->stdout(str_pad($script->enabled ? 'on' : 'off', 6), $script->enabled ? Console::FG_GREEN : Console::FG_GREY);
            $this->stdout($script->name . "\n");
        }

        return ExitCode::OK;
    }
}
