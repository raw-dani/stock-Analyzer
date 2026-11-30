<?php

declare(strict_types=1);

namespace app\commands;

use app\models\ScBacktestTrial;
use app\models\Stock;
use app\services\ConfluenceBacktestService;
use app\services\ConfluenceLearningService;
use app\services\MultiIndicatorStrategyService;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Console command untuk menjalankan Strategy Confluence Setup Learning secara batch.
 *
 * Contoh:
 *   php yii sc-learning/run NVDA
 *   php yii sc-learning/run ALL 24 quick
 *   php yii sc-learning/run ALL all deep
 */
class ScLearningController extends Controller
{
    /**
     * Jalankan Strategy Confluence Learning untuk 1 saham atau seluruh saham aktif.
     *
     * @param string $symbol Kode saham atau 'ALL'
     * @param string $timeframe '24' (1D), '0' (alias 1D), '1', '2', '4', atau 'all'
     * @param string $mode 'quick' atau 'deep'
     */
    public function actionRun(
        string $symbol = 'ALL',
        string $timeframe = 'all',
        string $mode = ConfluenceLearningService::MODE_QUICK
    ): int {
        $symbol = strtoupper(trim($symbol));
        $timeframes = ($timeframe === 'all')
            ? [
                MultiIndicatorStrategyService::TIMEFRAME_1H,
                MultiIndicatorStrategyService::TIMEFRAME_2H,
                MultiIndicatorStrategyService::TIMEFRAME_4H,
                MultiIndicatorStrategyService::TIMEFRAME_1D,
            ]
            : [MultiIndicatorStrategyService::normalizeTimeframe((int) $timeframe)];

        $validTfs = array_keys(MultiIndicatorStrategyService::getTimeframes());
        foreach ($timeframes as $tf) {
            if (!in_array($tf, $validTfs, true)) {
                $this->stderr("Timeframe tidak valid: {$tf}. Gunakan 1, 2, 4, 24 (1D), 0 (alias 1D), atau all.\n");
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

        $learner = new ConfluenceLearningService();
        $totalDone = 0;

        foreach ($stocks as $stock) {
            foreach ($timeframes as $tf) {
                $res = $learner->optimizeForStock($stock, $tf, [
                    'mode'   => $mode,
                    'source' => ScBacktestTrial::SOURCE_BATCH,
                ]);
                if (empty($res['success'])) {
                    $this->stdout(sprintf("%-6s TF=%2d : SKIP (%s)\n", $stock->symbol, $tf, $res['message'] ?? ''));
                    continue;
                }
                $best = $res['best_profile'];
                if ($best) {
                    $this->stdout(sprintf(
                        "%-6s TF=%2d | Best Score>=%-2d Mode=%-10s TP=%-9s T=%d V=%d | Net=%+6.2f%% PF=%4.2f OOS_WR=%5.1f%% | Kepastian=%5.1f%% (%d tests, %.0f ms)\n",
                        $stock->symbol,
                        $tf,
                        (int) $best->min_score,
                        $best->entry_mode,
                        $best->tp_model,
                        (int) $best->trend_filter,
                        (int) $best->volume_filter,
                        (float) $best->combined_net_return,
                        (float) $best->combined_profit_factor,
                        (float) $best->oos_win_rate,
                        (float) $best->certainty_score,
                        (int) $res['tested_count'],
                        (float) $res['elapsed_ms']
                    ));
                    $totalDone++;
                }
            }
        }

        $this->stdout("Selesai! Total kombinasi saham x timeframe terlatih: {$totalDone}\n");
        return ExitCode::OK;
    }
}
