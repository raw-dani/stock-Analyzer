<?php

declare(strict_types=1);

namespace app\services;

use app\models\RsiBacktestTrial;
use app\models\RsiLearningProfile;
use app\models\Stock;
use Yii;

/**
 * RsiLearningService
 *
 * Mesin pembelajaran adaptif & memori historis untuk strategi RSI per kode saham dan timeframe.
 * - Merekam setiap hasil backtest (manual maupun auto-learning) ke database.
 * - Mengakumulasi metrik profitabilitas, konsistensi lintas horizon & snapshot tanggal baru,
 *   serta menghitung Tingkat Kepastian Setup (Certainty Score 0-100%).
 * - Mencari dan menerapkan setup paling menguntungkan (RSI Period, TP Model, Trend/Candle Guard)
 *   secara independen untuk setiap kombinasi (kode saham × timeframe).
 */
final class RsiLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    private const QUICK_PERIODS = [5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 16, 18, 21, 24];
    private const DEEP_PERIODS  = [5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25];

    /** @var array<int, bool> */
    private static array $readyDbIds = [];

    private RsiBacktestService $backtestService;
    private RsiDoubleBottomService $rsiService;

    public function __construct(
        ?RsiBacktestService $backtestService = null,
        ?RsiDoubleBottomService $rsiService = null
    ) {
        $this->backtestService = $backtestService ?? new RsiBacktestService();
        $this->rsiService = $rsiService ?? new RsiDoubleBottomService();
    }

    /**
     * Pastikan tabel RSI Learning tersedia (auto-provision bila migrasi belum dijalankan di server produksi).
     */
    public function ensureTablesReady(): bool
    {
        try {
            $db = Yii::$app->db;
            $dbId = spl_object_id($db);
            if (!empty(self::$readyDbIds[$dbId])) {
                return true;
            }

            $hasProfile = $db->getTableSchema(RsiLearningProfile::tableName(), true) !== null;
            $hasTrial = $db->getTableSchema(RsiBacktestTrial::tableName(), true) !== null;
            if ($hasProfile && $hasTrial) {
                self::$readyDbIds[$dbId] = true;
                return true;
            }

            $migFile = Yii::getAlias('@app/migrations/m261129_072000_create_rsi_learning_tables.php');
            if (is_file($migFile)) {
                require_once $migFile;
                $mig = new \m261129_072000_create_rsi_learning_tables(['db' => $db, 'compact' => true]);
                ob_start();
                try {
                    $mig->safeUp();
                } finally {
                    ob_end_clean();
                }

                if ($db->getTableSchema('{{%migration}}', true) !== null) {
                    $exists = (bool) $db->createCommand(
                        'SELECT 1 FROM {{%migration}} WHERE version = :v',
                        [':v' => 'm261129_072000_create_rsi_learning_tables']
                    )->queryScalar();
                    if (!$exists) {
                        $db->createCommand()->insert('{{%migration}}', [
                            'version' => 'm261129_072000_create_rsi_learning_tables',
                            'apply_time' => time(),
                        ])->execute();
                    }
                }
            }

            $readyNow = ($db->getTableSchema(RsiLearningProfile::tableName(), true) !== null)
                && ($db->getTableSchema(RsiBacktestTrial::tableName(), true) !== null);
            if ($readyNow) {
                self::$readyDbIds[$dbId] = true;
            }
            return $readyNow;
        } catch (\Throwable $e) {
            Yii::warning('RSI Learning schema check/init failed: ' . $e->getMessage(), __METHOD__);
            return false;
        }
    }

    /**
     * Rekam satu hasil backtest ke dalam profil pembelajaran & log trial.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = RsiBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?RsiLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params = $backtestResult['params'] ?? [];
        $train  = $backtestResult['train'] ?? [];
        $test   = $backtestResult['test'] ?? [];
        $comb   = $backtestResult['combined'] ?? [];

        $timeframe     = (int) ($params['timeframe'] ?? RsiBacktestService::TIMEFRAME_1D);
        $rsiPeriod     = (int) ($params['rsiPeriod'] ?? 14);
        $tpModel       = (string) ($params['tpModel'] ?? 'adaptive');
        $trendFilter   = !empty($params['trendFilter']) ? 1 : 0;
        $candleConfirm = !empty($params['candleConfirmation']) ? 1 : 0;
        $lookbackBars  = (int) ($params['lookbackCandles'] ?? 300);
        $barsLoaded    = (int) ($params['totalBarsLoaded'] ?? 0);
        $lastBarDate   = substr((string) ($params['lastBarDate'] ?? ($params['testRange']['end'] ?? '')), 0, 32);

        $isWr      = (float) ($train['win_rate'] ?? 0.0);
        $oosWr     = (float) ($test['win_rate'] ?? 0.0);
        $oosPf     = (float) ($test['profit_factor'] ?? 0.0);
        $oosNet    = (float) ($test['total_net_return'] ?? 0.0);
        $oosTrades = (int) ($test['total_signals'] ?? 0);

        $combWr     = (float) ($comb['win_rate'] ?? 0.0);
        $combPf     = (float) ($comb['profit_factor'] ?? 0.0);
        $combNet    = (float) ($comb['total_net_return'] ?? 0.0);
        $totalTrade = (int) ($comb['total_signals'] ?? 0);

        $now = time();
        $profile = RsiLearningProfile::findOne([
            'stock_id'       => (int) $stock->id,
            'timeframe'      => $timeframe,
            'rsi_period'     => $rsiPeriod,
            'tp_model'       => $tpModel,
            'trend_filter'   => $trendFilter,
            'candle_confirm' => $candleConfirm,
        ]);

        if ($profile === null) {
            $profile = new RsiLearningProfile();
            $profile->stock_id       = (int) $stock->id;
            $profile->symbol         = (string) $stock->symbol;
            $profile->timeframe      = $timeframe;
            $profile->rsi_period     = $rsiPeriod;
            $profile->tp_model       = $tpModel;
            $profile->trend_filter   = $trendFilter;
            $profile->candle_confirm = $candleConfirm;
            $profile->backtest_count = 0;
            $profile->is_best        = 0;
        }

        $prevBacktestCount = (int) $profile->backtest_count;
        $prevLastBarDate   = (string) ($profile->last_bar_date ?? '');
        $prevLastLookback  = (int) ($profile->last_lookback_bars ?? 0);

        $meta = $profile->getDecodedTestedMeta();
        $isNewerDate   = ($lastBarDate !== '' && $prevLastBarDate !== '' && strcmp($lastBarDate, $prevLastBarDate) > 0);
        $isNewSnapshot = ($prevBacktestCount === 0) || ($lastBarDate !== '' && !in_array($lastBarDate, $meta['dates'], true));
        $isNewLookback = ($lookbackBars > 0 && !in_array($lookbackBars, $meta['lookbacks'], true));

        if ($lastBarDate !== '' && !in_array($lastBarDate, $meta['dates'], true)) {
            $meta['dates'][] = $lastBarDate;
            if (count($meta['dates']) > 50) {
                $meta['dates'] = array_slice($meta['dates'], -50);
            }
        }
        if ($lookbackBars > 0 && !in_array($lookbackBars, $meta['lookbacks'], true)) {
            $meta['lookbacks'][] = $lookbackBars;
            sort($meta['lookbacks']);
        }

        $profile->backtest_count   = $prevBacktestCount + 1;
        $profile->unique_snapshots = count($meta['dates']);
        $profile->unique_lookbacks = count($meta['lookbacks']);
        $profile->tested_meta      = json_encode($meta);

        $shouldOverwriteLatest = ($prevBacktestCount === 0)
            || $isNewerDate
            || ($lookbackBars >= $prevLastLookback);

        if ($shouldOverwriteLatest) {
            $profile->last_bar_date          = $lastBarDate;
            $profile->last_lookback_bars     = $lookbackBars;
            $profile->oos_win_rate           = round($oosWr, 2);
            $profile->oos_profit_factor      = round($oosPf, 2);
            $profile->oos_net_return         = round($oosNet, 2);
            $profile->oos_trades             = $oosTrades;
            $profile->combined_win_rate      = round($combWr, 2);
            $profile->combined_profit_factor = round($combPf, 2);
            $profile->combined_net_return    = round($combNet, 2);
            $profile->total_trades           = $totalTrade;
        }

        // Hitung rata-rata kumulatif lintas pengujian (horizon/snapshot baru memberi bobot adaptif)
        if ($prevBacktestCount === 0) {
            $profile->avg_oos_net_return = round($oosNet, 2);
            $profile->avg_profit_factor  = round(min($combPf, 15.0), 2);
            $profile->avg_win_rate       = round($combWr, 2);
        } elseif ($isNewSnapshot || $isNewLookback || $source === RsiBacktestTrial::SOURCE_MANUAL) {
            $n = min((int) $profile->backtest_count, 20);
            $alpha = max(0.20, 1.0 / $n);
            $profile->avg_oos_net_return = round(((1.0 - $alpha) * (float) $profile->avg_oos_net_return) + ($alpha * $oosNet), 2);
            $profile->avg_profit_factor  = round(((1.0 - $alpha) * (float) $profile->avg_profit_factor) + ($alpha * min($combPf, 15.0)), 2);
            $profile->avg_win_rate       = round(((1.0 - $alpha) * (float) $profile->avg_win_rate) + ($alpha * $combWr), 2);
        }

        $profile->certainty_score = $this->calculateCertaintyScore([
            'total_trades'     => (int) $profile->total_trades,
            'oos_trades'       => (int) $profile->oos_trades,
            'is_win_rate'      => $isWr,
            'oos_win_rate'     => (float) $profile->oos_win_rate,
            'combined_pf'      => (float) $profile->combined_profit_factor,
            'oos_pf'           => (float) $profile->oos_profit_factor,
            'combined_net'     => (float) $profile->combined_net_return,
            'oos_net'          => (float) $profile->oos_net_return,
            'backtest_count'   => (int) $profile->backtest_count,
            'unique_snapshots' => (int) $profile->unique_snapshots,
            'unique_lookbacks' => (int) $profile->unique_lookbacks,
        ]);

        $profile->composite_score = $this->calculateCompositeScore([
            'total_trades'    => (int) $profile->total_trades,
            'oos_trades'      => (int) $profile->oos_trades,
            'combined_wr'     => (float) $profile->combined_win_rate,
            'oos_wr'          => (float) $profile->oos_win_rate,
            'combined_pf'     => (float) $profile->combined_profit_factor,
            'oos_pf'          => (float) $profile->oos_profit_factor,
            'combined_net'    => (float) $profile->combined_net_return,
            'oos_net'         => (float) $profile->oos_net_return,
            'avg_oos_net'     => (float) $profile->avg_oos_net_return,
            'certainty_score' => (float) $profile->certainty_score,
        ]);

        $profile->last_tested_at = $now;
        $profile->save(false);

        // Simpan log trial
        $trial = new RsiBacktestTrial();
        $trial->profile_id             = (int) $profile->id;
        $trial->stock_id               = (int) $stock->id;
        $trial->symbol                 = (string) $stock->symbol;
        $trial->timeframe              = $timeframe;
        $trial->rsi_period             = $rsiPeriod;
        $trial->tp_model               = $tpModel;
        $trial->trend_filter           = $trendFilter;
        $trial->candle_confirm         = $candleConfirm;
        $trial->lookback_candles       = $lookbackBars;
        $trial->bars_loaded            = $barsLoaded;
        $trial->last_bar_date          = $lastBarDate;
        $trial->source                 = $source;
        $trial->is_win_rate            = round($isWr, 2);
        $trial->oos_win_rate           = round($oosWr, 2);
        $trial->oos_profit_factor      = round($oosPf, 2);
        $trial->oos_net_return         = round($oosNet, 2);
        $trial->oos_trades             = $oosTrades;
        $trial->combined_win_rate      = round($combWr, 2);
        $trial->combined_profit_factor = round($combPf, 2);
        $trial->combined_net_return    = round($combNet, 2);
        $trial->total_trades           = $totalTrade;
        $trial->created_at             = $now;
        $trial->save(false);

        if ($refreshBest) {
            $this->refreshBestProfile((int) $stock->id, $timeframe);
            $profile->refresh();
        }

        return $profile;
    }

    /**
     * Jalankan proses Auto-Learning untuk menemukan setup paling menguntungkan
     * bagi 1 kode saham pada 1 timeframe spesifik.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database RSI Learning belum tersedia. Jalankan php yii migrate/up terlebih dahulu.',
            ];
        }
        $t0 = microtime(true);
        $mode = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLookback = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $source = (string) ($options['source'] ?? RsiBacktestTrial::SOURCE_LEARNING);

        $periods = ($mode === self::MODE_DEEP) ? self::DEEP_PERIODS : self::QUICK_PERIODS;
        $tpModels = ['adaptive', 'standard'];
        $filterCombos = ($mode === self::MODE_DEEP)
            ? [[1, 1], [1, 0], [0, 1], [0, 0]]
            : [[1, 1], [1, 0], [0, 1]];

        // Muat candle 1 kali saja (termasuk warm-up ekstra untuk horizon 500 bar di mode deep)
        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLookback, 500) : max($primaryLookback, 350);
        [$allCandles, $approx] = $this->rsiService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback);

        if (count($allCandles) < 35) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . RsiDoubleBottomService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk learning.',
            ];
        }

        $primaryCandles = array_slice($allCandles, -$primaryLookback);
        $candidates = [];
        $testedCount = 0;

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($periods as $period) {
                if (count($primaryCandles) < $period + 25) {
                    continue;
                }
                foreach ($tpModels as $tpModel) {
                    foreach ($filterCombos as [$trendF, $candleF]) {
                        $bt = $this->backtestService->runStockBacktest($stock, [
                            'timeframe'          => $timeframe,
                            'rsiPeriod'          => $period,
                            'lookbackCandles'    => $primaryLookback,
                            'feePct'             => $feePct,
                            'slippagePct'        => $slippagePct,
                            'trendFilter'        => (bool) $trendF,
                            'candleConfirmation' => (bool) $candleF,
                            'tpModel'            => $tpModel,
                            'candles'            => $primaryCandles,
                            'approximated'       => $approx,
                        ]);
                        $testedCount++;
                        if (empty($bt['success'])) {
                            continue;
                        }
                        $prof = $this->recordBacktestResult($stock, $bt, $source, false);
                        if ($prof !== null) {
                            $candidates[] = [
                                'profile' => $prof,
                                'period'  => $period,
                                'tpModel' => $tpModel,
                                'trendF'  => $trendF,
                                'candleF' => $candleF,
                                'score'   => (float) $prof->composite_score,
                            ];
                        }
                    }
                }
            }

            // Multi-Horizon Verification: uji ulang kandidat terbaik di rentang bar berbeda (150 & 500)
            // agar setup yang menang bukan kebetulan pada 1 panjang window saja.
            usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $topVerifyCount = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === RsiBacktestService::TIMEFRAME_1D || count($allCandles) >= 400) ? [150, 500] : [150];

            foreach (array_slice($candidates, 0, $topVerifyCount) as $cand) {
                foreach ($extraLookbacks as $lb) {
                    if ($lb === $primaryLookback || count($allCandles) < min($lb, 120)) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -$lb);
                    if (count($subCandles) < $cand['period'] + 25) {
                        continue;
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'          => $timeframe,
                        'rsiPeriod'          => $cand['period'],
                        'lookbackCandles'    => $lb,
                        'feePct'             => $feePct,
                        'slippagePct'        => $slippagePct,
                        'trendFilter'        => (bool) $cand['trendF'],
                        'candleConfirmation' => (bool) $cand['candleF'],
                        'tpModel'            => $cand['tpModel'],
                        'candles'            => $subCandles,
                        'approximated'       => $approx,
                    ]);
                    $testedCount++;
                    if (!empty($btExtra['success'])) {
                        $this->recordBacktestResult($stock, $btExtra, $source, false);
                    }
                }
            }

            $bestProfile = $this->refreshBestProfile((int) $stock->id, $timeframe);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }

        $elapsedMs = round((microtime(true) - $t0) * 1000, 1);

        return [
            'success'      => true,
            'stock'        => $stock,
            'timeframe'    => $timeframe,
            'mode'         => $mode,
            'tested_count' => $testedCount,
            'elapsed_ms'   => $elapsedMs,
            'best_profile' => $bestProfile,
            'leaderboard'  => $this->getLeaderboard((int) $stock->id, $timeframe, 15),
            'by_period'    => $this->getBestByPeriod((int) $stock->id, $timeframe),
        ];
    }

    /**
     * Evaluasi dan tandai 1 setup pemenang (is_best = 1) untuk pasangan (stock_id, timeframe).
     */
    public function refreshBestProfile(int $stockId, int $timeframe): ?RsiLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }

        try {
            $profiles = RsiLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];

            RsiLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            RsiLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;

            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?RsiLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            return RsiLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return RsiLearningProfile[]
     */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            return RsiLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil performa terbaik untuk tiap nilai rsi_period (5..25) pada 1 saham & timeframe.
     *
     * @return array<int, RsiLearningProfile>
     */
    public function getBestByPeriod(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = RsiLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $byPeriod = [];
        foreach ($all as $p) {
            $per = (int) $p->rsi_period;
            if (!isset($byPeriod[$per])) {
                $byPeriod[$per] = $p;
            }
        }
        ksort($byPeriod);
        return array_values($byPeriod);
    }

    /**
     * Ringkasan setup terbaik di seluruh timeframe (1H, 2H, 4H, 1D) untuk 1 saham.
     *
     * @return array<int, RsiLearningProfile|null>
     */
    public function getCrossTimeframeSummary(int $stockId): array
    {
        $out = [];
        foreach ([1, 2, 4, 24] as $tf) {
            $out[$tf] = $this->getBestSetup($stockId, $tf);
        }
        return $out;
    }

    /**
     * Peta [stock_id => rsi_period] terbaik untuk timeframe tertentu (dipakai di Scanner Index).
     *
     * @return array<int, int>
     */
    public function getLearnedPeriodMap(int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $rows = RsiLearningProfile::find()
                ->select(['stock_id', 'rsi_period'])
                ->where(['timeframe' => $timeframe, 'is_best' => 1])
                ->asArray()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['stock_id']] = (int) $r['rsi_period'];
        }
        return $map;
    }

    /**
     * Peta [stock_id => array] info profil terbaik per saham di 1 timeframe (untuk badge di Scanner Index).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLearnedProfileMap(int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $rows = RsiLearningProfile::find()
                ->where(['timeframe' => $timeframe, 'is_best' => 1])
                ->asArray()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['stock_id']] = $r;
        }
        return $map;
    }

    /**
     * Hitung Tingkat Kepastian Statistik (Certainty Score 0-100%).
     * Nilai meningkat seiring jumlah sample trade, pengulangan uji, variasi snapshot tanggal, dan variasi lookback.
     */
    public function calculateCertaintyScore(array $m): float
    {
        $totalTrades = max(0, (int) ($m['total_trades'] ?? 0));
        $oosTrades   = max(0, (int) ($m['oos_trades'] ?? 0));
        $isWr        = (float) ($m['is_win_rate'] ?? 0.0);
        $oosWr       = (float) ($m['oos_win_rate'] ?? 0.0);
        $combPf      = (float) ($m['combined_pf'] ?? 0.0);
        $oosPf       = (float) ($m['oos_pf'] ?? 0.0);
        $combNet     = (float) ($m['combined_net'] ?? 0.0);
        $oosNet      = (float) ($m['oos_net'] ?? 0.0);
        $runs        = max(1, (int) ($m['backtest_count'] ?? 1));
        $snapshots   = max(1, (int) ($m['unique_snapshots'] ?? 1));
        $lookbacks   = max(1, (int) ($m['unique_lookbacks'] ?? 1));

        // 1. Sample Adequacy (maks 35 pts)
        $sampleScore = min(25.0, 25.0 * sqrt(min($totalTrades, 25) / 25.0))
                     + min(10.0, 10.0 * sqrt(min($oosTrades, 8) / 8.0));

        // 2. Pengujian Berulang & Kedalaman Validasi (maks 30 pts)
        $depthScore = min(12.0, $snapshots * 4.0)
                    + min(10.0, $lookbacks * 3.5)
                    + min(8.0, $runs * 1.5);

        // 3. Stabilitas In-Sample vs Out-of-Sample (maks 20 pts)
        $stabilityScore = 0.0;
        if ($oosTrades > 0) {
            $wrGap = abs($isWr - $oosWr);
            $stabilityScore += max(0.0, 12.0 - ($wrGap * 0.30));
            if ($oosPf >= 1.1 && $combPf >= 1.1) {
                $stabilityScore += 8.0;
            } elseif ($oosPf >= 1.0 && $combPf >= 1.0) {
                $stabilityScore += 4.0;
            }
        }

        // 4. Kekuatan Ekspektansi Profit (maks 15 pts)
        $edgeScore = 0.0;
        if ($combNet > 0) {
            $edgeScore += 5.0;
        }
        if ($oosNet > 0) {
            $edgeScore += 5.0;
        }
        if ($combPf >= 1.5 && ($oosTrades === 0 || $oosPf >= 1.3)) {
            $edgeScore += 5.0;
        }

        return round(min(100.0, max(5.0, $sampleScore + $depthScore + $stabilityScore + $edgeScore)), 2);
    }

    /**
     * Hitung Skor Komposit Penentuan Setup Terbaik (Profitabilitas + Stabilitas OOS + Reliabilitas Sampel).
     */
    public function calculateCompositeScore(array $m): float
    {
        $totalTrades = max(0, (int) ($m['total_trades'] ?? 0));
        $oosTrades   = max(0, (int) ($m['oos_trades'] ?? 0));
        $combWr      = (float) ($m['combined_wr'] ?? 0.0);
        $oosWr       = (float) ($m['oos_wr'] ?? 0.0);
        $combPf      = min((float) ($m['combined_pf'] ?? 0.0), 5.0);
        $oosPf       = min((float) ($m['oos_pf'] ?? 0.0), 5.0);
        $combNet     = (float) ($m['combined_net'] ?? 0.0);
        $oosNet      = (float) ($m['oos_net'] ?? 0.0);
        $avgOosNet   = (float) ($m['avg_oos_net'] ?? $oosNet);
        $certainty   = (float) ($m['certainty_score'] ?? 0.0);

        if ($totalTrades === 0) {
            return -999.0;
        }

        $tradeReliability = min(1.0, sqrt($totalTrades / 10.0));
        $oosReliability   = min(1.0, sqrt($oosTrades / 5.0));

        // Capping OOS Profit Factor adaptif agar PF=99.90 dari 1-3 trade OOS tidak memalsukan peringkat
        $maxAllowedOosPf = ($oosTrades < 5) ? (1.2 + ($oosTrades * 0.45)) : 5.0;
        $cappedOosPf = min($oosPf, $maxAllowedOosPf);

        // Penalti bila transaksi terlalu sedikit (< 5 trade) atau secara keseluruhan tidak mencetak profit
        $lowSamplePenalty = ($totalTrades < 5) ? -45.0 : 0.0;
        $unprofitablePenalty = ($combNet <= 0.0 || $combPf < 1.0) ? -35.0 : 0.0;

        $profitComponent = ($combNet * 1.2)
            + ($avgOosNet * 1.5)
            + (($combPf - 1.0) * 12.0)
            + (($cappedOosPf - 1.0) * 8.0 * $oosReliability)
            + (($combWr - 50.0) * 0.30)
            + (($oosWr - 50.0) * 0.25 * $oosReliability);

        $rawScore = ($profitComponent * (0.55 + (0.45 * $tradeReliability)))
            + ($certainty * 0.15)
            + $lowSamplePenalty
            + $unprofitablePenalty;

        return round($rawScore, 4);
    }
}
