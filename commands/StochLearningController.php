<?php

declare(strict_types=1);

namespace app\commands;

use app\models\Stock;
use app\services\StochasticService;
use app\services\StochLearningService;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Console command untuk menjalankan Stochastic Setup Learning secara batch pada saham & timeframe.
 *
 * Contoh:
 *   php yii stoch-learning/run AMZN
 *   php yii stoch-learning/run AMZN 24 quick
 *   php yii stoch-learning/run ALL all deep
 */
class StochLearningController extends Controller
{
    /**
     * Jalankan Stochastic Learning untuk 1 saham atau seluruh saham aktif.
     *
     * @param string $symbol Kode saham atau 'ALL'
     * @param string $timeframe '1', '2', '4', '24', atau 'all'
     * @param string $mode 'quick' atau 'deep'
     */
    public function actionRun(string $symbol = 'ALL', string $timeframe = 'all', string $mode = StochLearningService::MODE_QUICK): int
    {
        $symbol = strtoupper(trim($symbol));
        $timeframes = ($timeframe === 'all') ? [1, 2, 4, 24] : [(int) $timeframe];
        $validTfs = array_keys(StochasticService::getTimeframes());
        foreach ($timeframes as $tf) {
            if (!in_array($tf, $validTfs, true)) {
                $this->stderr("Timeframe tidak valid: {$tf}. Gunakan 1, 2, 4, 24, atau all.\n");
                return ExitCode::DATAERR;
            }
        }

        $query = Stock::find()->where(['active' => true])->orderBy(['symbol' => SORT_ASC]);
        if ($symbol !== 'ALL') {
            $query->andWhere(['symbol' => $symbol]);
        }
        $stocks = $query->all();

        if (empty($stocks)) {
            $this->stderr("Saham '{$symbol}' tidak ditemukan.\n");
            return ExitCode::DATAERR;
        }

        $learner = new StochLearningService();
        $totalDone = 0;

        foreach ($stocks as $stock) {
            foreach ($timeframes as $tf) {
                $res = $learner->optimizeForStock($stock, $tf, [
                    'mode'   => $mode,
                    'source' => \app\models\StochBacktestTrial::SOURCE_BATCH,
                ]);
                if (empty($res['success'])) {
                    $this->stdout(sprintf("%-6s TF=%2d : SKIP (%s)\n", $stock->symbol, $tf, $res['message'] ?? ''));
                    continue;
                }
                $best = $res['best_profile'];
                if ($best) {
                    $this->stdout(sprintf(
                        "%-6s TF=%2d | Best %-15s %-8s T=%d C=%d | Net=%+6.2f%% PF=%4.2f OOS_WR=%5.1f%% | Kepastian=%5.1f%% (%d tests, %.0f ms)\n",
                        $stock->symbol,
                        $tf,
                        $best->getSetupLabel(),
                        $best->tp_model,
                        $best->trend_filter,
                        $best->candle_confirm,
                        $best->combined_net_return,
                        $best->combined_profit_factor,
                        $best->oos_win_rate,
                        $best->certainty_score,
                        $res['tested_count'],
                        $res['elapsed_ms']
                    ));
                }
                $totalDone++;
            }
        }

        $this->stdout("Selesai Stochastic learning {$totalDone} kombinasi saham x timeframe.\n");
        return ExitCode::OK;
    }
}
