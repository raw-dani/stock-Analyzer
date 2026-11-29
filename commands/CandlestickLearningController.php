<?php

declare(strict_types=1);

namespace app\commands;

use app\models\CandleBacktestTrial;
use app\models\Stock;
use app\services\CandlestickLearningService;
use app\services\CandlestickService;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Console command untuk menjalankan Candlestick Setup Learning secara batch pada saham & timeframe.
 *
 * Contoh:
 *   php yii candlestick-learning/run AMZN
 *   php yii candlestick-learning/run AMZN 24 quick
 *   php yii candlestick-learning/run ALL all deep
 */
class CandlestickLearningController extends Controller
{
    /**
     * Jalankan Candlestick Learning untuk 1 saham atau seluruh saham aktif.
     *
     * @param string $symbol Kode saham atau 'ALL'
     * @param string $timeframe '1', '2', '4', '24', atau 'all'
     * @param string $mode 'quick' atau 'deep'
     */
    public function actionRun(string $symbol = 'ALL', string $timeframe = 'all', string $mode = CandlestickLearningService::MODE_QUICK): int
    {
        $symbol     = strtoupper(trim($symbol));
        $timeframes = ($timeframe === 'all') ? [1, 2, 4, 24] : [(int) $timeframe];
        $validTfs   = array_keys(CandlestickService::getTimeframes());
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

        $learner   = new CandlestickLearningService();
        $totalDone = 0;

        foreach ($stocks as $stock) {
            foreach ($timeframes as $tf) {
                $res = $learner->optimizeForStock($stock, $tf, [
                    'mode'   => $mode,
                    'source' => CandleBacktestTrial::SOURCE_CLI,
                ]);
                if (empty($res['success'])) {
                    $this->stdout(sprintf("%-6s TF=%2d : SKIP (%s)\n", $stock->symbol, $tf, $res['message'] ?? ''));
                    continue;
                }
                $best = $res['best_profile'];
                if ($best) {
                    $this->stdout(sprintf(
                        "%-6s TF=%2d | Best %-22s %-9s T=%d V=%d | Net=%+6.2f%% PF=%4.2f OOS_WR=%5.1f%% | Kepastian=%5.1f%% (%d tests, %.0f ms)\n",
                        $stock->symbol,
                        $tf,
                        $best->getSetupLabel(),
                        $best->tp_model,
                        $best->trend_filter,
                        $best->vol_confirm,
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

        $this->stdout("Selesai Candlestick learning {$totalDone} kombinasi saham x timeframe.\n");
        return ExitCode::OK;
    }
}
