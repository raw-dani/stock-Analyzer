<?php

declare(strict_types=1);

namespace app\commands;

use app\models\Stock;
use app\models\TbBacktestTrial;
use app\services\TripleBottomLearningService;
use app\services\TripleBottomService;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Console command untuk menjalankan Triple Bottom & IHS Setup Learning secara batch.
 *
 * Contoh:
 *   php yii tb-learning/run AAPL
 *   php yii tb-learning/run ALL 0 quick
 *   php yii tb-learning/run ALL all deep
 */
class TbLearningController extends Controller
{
    /**
     * Jalankan Triple Bottom Learning untuk 1 saham atau seluruh saham aktif.
     *
     * @param string $symbol Kode saham atau 'ALL'
     * @param string $timeframe '0' (1D), '1', '2', '4', '24' (alias 1D), atau 'all'
     * @param string $mode 'quick' atau 'deep'
     * @param string $patternType 'ALL', 'TRIPLE_BOTTOM', 'INVERSE_HEAD_AND_SHOULDERS', atau 'SHAKEOUT_LOW'
     */
    public function actionRun(
        string $symbol = 'ALL',
        string $timeframe = 'all',
        string $mode = TripleBottomLearningService::MODE_QUICK,
        string $patternType = TripleBottomService::PATTERN_ALL
    ): int {
        $symbol = strtoupper(trim($symbol));
        $timeframes = ($timeframe === 'all')
            ? [
                TripleBottomService::TIMEFRAME_1H,
                TripleBottomService::TIMEFRAME_2H,
                TripleBottomService::TIMEFRAME_4H,
                TripleBottomService::TIMEFRAME_1D,
            ]
            : [TripleBottomService::normalizeTimeframe((int) $timeframe)];

        $validTfs = array_keys(TripleBottomService::getTimeframes());
        foreach ($timeframes as $tf) {
            if (!in_array($tf, $validTfs, true)) {
                $this->stderr("Timeframe tidak valid: {$tf}. Gunakan 0 (1D), 1, 2, 4, 24 (alias 1D), atau all.\n");
                return ExitCode::DATAERR;
            }
        }

        if (!array_key_exists($patternType, TripleBottomService::getPatternTypes())) {
            $patternType = TripleBottomService::PATTERN_ALL;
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

        $learner = new TripleBottomLearningService();
        $totalDone = 0;

        foreach ($stocks as $stock) {
            foreach ($timeframes as $tf) {
                $res = $learner->optimizeForStock($stock, $tf, [
                    'mode'        => $mode,
                    'patternType' => $patternType,
                    'source'      => TbBacktestTrial::SOURCE_BATCH,
                ]);
                if (empty($res['success'])) {
                    $this->stdout(sprintf("%-6s TF=%2d : SKIP (%s)\n", $stock->symbol, $tf, $res['message'] ?? ''));
                    continue;
                }
                $best = $res['best_profile'];
                if ($best) {
                    $this->stdout(sprintf(
                        "%-6s TF=%2d | Best Tol=%.1f%% Mode=%-8s TP=%-9s T=%d V=%d | Net=%+6.2f%% PF=%4.2f OOS_WR=%5.1f%% | Kepastian=%5.1f%% (%d tests, %.0f ms)\n",
                        $stock->symbol,
                        $tf,
                        (float) $best->tolerance_pct,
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
