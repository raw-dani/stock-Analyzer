<?php

declare(strict_types=1);

namespace app\commands;

use app\models\BpBacktestTrial;
use app\models\Stock;
use app\services\BullishPatternLearningService;
use app\services\BullishPatternService;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Console command untuk menjalankan Bullish Pattern Setup Learning secara batch.
 *
 * Contoh:
 *   php yii bp-learning/run AAPL
 *   php yii bp-learning/run ALL 0 quick
 *   php yii bp-learning/run ALL all deep
 */
class BpLearningController extends Controller
{
    /**
     * Jalankan Bullish Pattern Learning untuk 1 saham atau seluruh saham aktif.
     *
     * @param string $symbol Kode saham atau 'ALL'
     * @param string $timeframe '0' (1D), '1', '2', '4', '24' (alias 1D), atau 'all'
     * @param string $mode 'quick' atau 'deep'
     * @param string $patternType 'ALL', 'CUP_AND_HANDLE', 'BULLISH_FLAG', 'BULLISH_PENNANT', 'BULLISH_RECTANGLE', atau 'ASCENDING_TRIANGLE'
     */
    public function actionRun(
        string $symbol = 'ALL',
        string $timeframe = 'all',
        string $mode = BullishPatternLearningService::MODE_QUICK,
        string $patternType = BullishPatternService::PATTERN_ALL
    ): int {
        $symbol = strtoupper(trim($symbol));
        $timeframes = ($timeframe === 'all')
            ? [
                BullishPatternService::TIMEFRAME_1H,
                BullishPatternService::TIMEFRAME_2H,
                BullishPatternService::TIMEFRAME_4H,
                BullishPatternService::TIMEFRAME_1D,
            ]
            : [BullishPatternService::normalizeTimeframe((int) $timeframe)];

        $validTfs = array_keys(BullishPatternService::getTimeframes());
        foreach ($timeframes as $tf) {
            if (!in_array($tf, $validTfs, true)) {
                $this->stderr("Timeframe tidak valid: {$tf}. Gunakan 0 (1D), 1, 2, 4, 24 (alias 1D), atau all.\n");
                return ExitCode::DATAERR;
            }
        }

        if (!array_key_exists($patternType, BullishPatternService::getPatternTypes())) {
            $patternType = BullishPatternService::PATTERN_ALL;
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

        $learner = new BullishPatternLearningService();
        $totalDone = 0;

        foreach ($stocks as $stock) {
            foreach ($timeframes as $tf) {
                $res = $learner->optimizeForStock($stock, $tf, [
                    'mode'        => $mode,
                    'patternType' => $patternType,
                    'source'      => BpBacktestTrial::SOURCE_BATCH,
                ]);
                if (empty($res['success'])) {
                    $this->stdout(sprintf("%-6s TF=%2d : SKIP (%s)\n", $stock->symbol, $tf, $res['message'] ?? ''));
                    continue;
                }
                $best = $res['best_profile'];
                if ($best) {
                    $this->stdout(sprintf(
                        "%-6s TF=%2d | Best Pat=%-18s Mode=%-8s TP=%-9s T=%d V=%d | Net=%+6.2f%% PF=%4.2f OOS_WR=%5.1f%% | Kepastian=%5.1f%% (%d tests, %.0f ms)\n",
                        $stock->symbol,
                        $tf,
                        $best->pattern_type,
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

        $this->stdout("Selesai learning {$totalDone} kombinasi saham x timeframe.\n");
        return ExitCode::OK;
    }
}
