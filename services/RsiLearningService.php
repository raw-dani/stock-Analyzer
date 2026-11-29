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
        return BacktestMetricsHelper::ensureTablesReady(
            [RsiLearningProfile::tableName(), RsiBacktestTrial::tableName()],
            '@app/migrations/m261129_072000_create_rsi_learning_tables.php',
            'm261129_072000_create_rsi_learning_tables'
        );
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

        $params        = $backtestResult['params'] ?? [];
        $timeframe     = (int) ($params['timeframe'] ?? RsiBacktestService::TIMEFRAME_1D);
        $rsiPeriod     = (int) ($params['rsiPeriod'] ?? 14);
        $tpModel       = (string) ($params['tpModel'] ?? 'adaptive');
        $trendFilter   = !empty($params['trendFilter']) ? 1 : 0;
        $candleConfirm = !empty($params['candleConfirmation']) ? 1 : 0;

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

        BacktestMetricsHelper::applyBacktestToProfile($profile, $backtestResult, $source, $now);
        $profile->save(false);

        $trial = new RsiBacktestTrial();
        $trial->profile_id     = (int) $profile->id;
        $trial->stock_id       = (int) $stock->id;
        $trial->symbol         = (string) $stock->symbol;
        $trial->timeframe      = $timeframe;
        $trial->rsi_period     = $rsiPeriod;
        $trial->tp_model       = $tpModel;
        $trial->trend_filter   = $trendFilter;
        $trial->candle_confirm = $candleConfirm;
        BacktestMetricsHelper::populateTrialFromBacktest($trial, $backtestResult, $source, $now);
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
        $tpModels = BacktestMetricsHelper::getTpModelNames();
        $filterCombos = ($mode === self::MODE_DEEP)
            ? [[1, 1], [1, 0], [0, 1], [0, 0]]
            : [[1, 1], [1, 0]];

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
     * Peta [stock_id => ['tp_model', 'tp_meta']] untuk mengkalibrasi TP live scanner index.
     *
     * @return array<int, array{tp_model: string, tp_meta: array}>
     */
    public function getLearnedTpOverrideMap(int $timeframe): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe);
        $map = [];
        foreach ($profiles as $stockId => $p) {
            $rawMeta = !empty($p['tested_meta']) ? json_decode((string) $p['tested_meta'], true) : null;
            $tpMeta = is_array($rawMeta['tp_stats'] ?? null) ? $rawMeta['tp_stats'] : [];
            $tpMeta['certainty_score'] = (float) ($p['certainty_score'] ?? ($tpMeta['certainty_score'] ?? 0.0));
            $map[$stockId] = [
                'tp_model' => (string) ($p['tp_model'] ?? 'adaptive'),
                'tp_meta'  => $tpMeta,
            ];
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
        return BacktestMetricsHelper::calculateCertaintyScore($m);
    }

    /**
     * Hitung Skor Komposit Penentuan Setup Terbaik (Profitabilitas + Stabilitas OOS + Reliabilitas Sampel).
     */
    public function calculateCompositeScore(array $m): float
    {
        return BacktestMetricsHelper::calculateCompositeScore($m);
    }
}
