<?php

namespace modules\wauw\console\controllers;

use craft\console\Controller;
use modules\wauw\services\ExchangeRates;
use Throwable;
use yii\console\ExitCode;

/**
 * Epic E1: `ddev craft wauw/exchange-rates/update` - meant to run once a day via an OS
 * cron entry (same idiom as the existing `php craft queue/run` cron on Combell, see
 * lightspeed-migration.md), not through Craft's own queue - a plain daily cron is more
 * robust/observable than a queue job that re-queues itself on a delay, and this project
 * already manages its own server cron.
 */
class ExchangeRatesController extends Controller {
    public function actionUpdate(): int {
        try {
            $rate = ExchangeRates::update();
        } catch (Throwable $e) {
            $this->stderr("Could not update the exchange rate: {$e->getMessage()}\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout("EUR -> USD rate updated to $rate\n");
        return ExitCode::OK;
    }
}
