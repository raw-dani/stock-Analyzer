<?php

declare(strict_types=1);

namespace app\services;

use app\models\Stock;
use app\models\StochBacktestTrial;
use app\models\StochLearningProfile;
use Yii;

/**
 * StochLearningService
 *
 * Mesin pembelajaran adaptif & memori historis untuk strategi Stochastic Oscillator per saham dan timeframe:
 * - Menguji berbagai kombinasi (%K, SmoothK, %D), TP Model (`tight`, `balanced`, `atr_smart`, `adaptive`, `standard`),
 *   serta filter Trend Guard & Bullish Candle Confirmation
 * - Memvalidasi kandidat terbaik secara multi-horizon (150 / 300 / 500 bar) untuk menjamin konsistensi Out-of-Sample
 * - Menghitung Certainty Score kumulatif (0-100%) & Composite Score (penalti posisi open/menggantung)
 * - Menyediakan peta override optimal untuk Scanner Index (useLearned=1) & kalibrasi TP1/TP2/TP3 live.
 */
final class StochLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var array<int, array{0: int, 1: int, 2: int}> */
    private const QUICK_CONFIGS = [
        [5, 3, 3],
        [9, 3, 3],
        [14, 3, 3],
        [14, 5, 3],
        [18, 3, 3],
        [21, 3, 5],
    ];

    /** @var int[] */
    private const DEEP_K_CANDIDATES = [5, 9, 14, 18, 21];

    /** @var array<int, array{0: int, 1: int}> */
    private const DEEP_SMOOTH_D_COMBOS = [
        [1, 3],
        [3, 3],
        [3, 5],
        [5, 3],
    ];

    private StochasticBacktestService $backtestService;
    private StochasticService $stochService;

    public function __construct(
        ?StochasticBacktestService $backtestService = null,
        ?StochasticService $stochService = null
    ) {
        $this->backtestService = $backtestService ?? new StochasticBacktestService();
        $this->stochService = $stochService ?? new StochasticService();
    }

    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [StochLearningProfile::tableName(), StochBacktestTrial::tableName()],
            '@app/migrations/m261129_154500_create_stoch_learning_tables.php',
            'm261129_154500_create_stoch_learning_tables'
        );
    }

    /**
     * Rekam satu hasil backtest Stochastic ke dalam profil pembelajaran & audit trial.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = StochBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?StochLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params        = $backtestResult['params'] ?? [];
        $timeframe     = (int) ($params['timeframe'] ?? StochasticBacktestService::TIMEFRAME_1D);
        $periodK       = (int) ($params['periodK'] ?? 14);
        $smoothK       = (int) ($params['smoothK'] ?? 3);
        $periodD       = (int) ($params['periodD'] ?? 3);
        $tpModel       = (string) ($params['tpModel'] ?? 'standard');
        $trendFilter   = !empty($params['trendFilter']) ? 1 : 0;
        $candleConfirm = !empty($params['candleConfirmation']) ? 1 : 0;

        $now = time();
        $profile = StochLearningProfile::findOne([
            'stock_id'       => (int) $stock->id,
            'timeframe'      => $timeframe,
            'period_k'       => $periodK,
            'smooth_k'       => $smoothK,
            'period_d'       => $periodD,
            'tp_model'       => $tpModel,
            'trend_filter'   => $trendFilter,
            'candle_confirm' => $candleConfirm,
        ]);

        if ($profile === null) {
            $profile = new StochLearningProfile();
            $profile->stock_id       = (int) $stock->id;
            $profile->symbol         = (string) $stock->symbol;
            $profile->timeframe      = $timeframe;
            $profile->period_k       = $periodK;
            $profile->smooth_k       = $smoothK;
            $profile->period_d       = $periodD;
            $profile->tp_model       = $tpModel;
            $profile->trend_filter   = $trendFilter;
            $profile->candle_confirm = $candleConfirm;
            $profile->backtest_count = 0;
            $profile->is_best        = 0;
        }

        BacktestMetricsHelper::applyBacktestToProfile($profile, $backtestResult, $source, $now);
        $profile->save(false);

        $trial = new StochBacktestTrial();
        $trial->profile_id     = (int) $profile->id;
        $trial->stock_id       = (int) $stock->id;
        $trial->symbol         = (string) $stock->symbol;
        $trial->timeframe      = $timeframe;
        $trial->period_k       = $periodK;
        $trial->smooth_k       = $smoothK;
        $trial->period_d       = $periodD;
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
     * Jalankan proses Auto-Learning Stochastic Oscillator untuk 1 saham pada 1 timeframe.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database Stochastic Learning belum tersedia.',
            ];
        }

        $t0 = microtime(true);
        $mode = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLookback = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $source = (string) ($options['source'] ?? StochBacktestTrial::SOURCE_LEARNING);

        if ($mode === self::MODE_DEEP) {
            $configs = [];
            foreach (self::DEEP_K_CANDIDATES as $k) {
                foreach (self::DEEP_SMOOTH_D_COMBOS as [$sk, $d]) {
                    if ($sk <= $k) {
                        $configs[] = [$k, $sk, $d];
                    }
                }
            }
            $filterCombos = [[1, 1], [1, 0], [0, 1], [0, 0]];
        } else {
            $configs = self::QUICK_CONFIGS;
            $filterCombos = [[1, 1], [1, 0]];
        }
        $tpModels = BacktestMetricsHelper::getTpModelNames();

        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLookback + 80, 580) : max($primaryLookback + 80, 460);
        [$allCandles, $approx] = $this->stochService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback, 35);

        if (count($allCandles) < 40) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . StochasticService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk Stochastic learning.',
            ];
        }

        $primarySlice = array_slice($allCandles, -($primaryLookback + 65));
        $candidates = [];
        $testedCount = 0;

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($configs as [$k, $sk, $d]) {
                if (count($primarySlice) < ($k + $sk + $d + 20)) {
                    continue;
                }
                foreach ($tpModels as $tpModel) {
                    foreach ($filterCombos as [$trendF, $candleF]) {
                        $bt = $this->backtestService->runStockBacktest($stock, [
                            'timeframe'          => $timeframe,
                            'periodK'            => $k,
                            'smoothK'            => $sk,
                            'periodD'            => $d,
                            'lookbackCandles'    => $primaryLookback,
                            'feePct'             => $feePct,
                            'slippagePct'        => $slippagePct,
                            'trendFilter'        => (bool) $trendF,
                            'candleConfirmation' => (bool) $candleF,
                            'tpModel'            => $tpModel,
                            'candles'            => $primarySlice,
                            'approximated'       => $approx,
                        ]);
                        $testedCount++;
                        if (empty($bt['success'])) {
                            continue;
                        }
                        $prof = $this->recordBacktestResult($stock, $bt, $source, false);
                        if ($prof !== null) {
                            $candidates[] = [
                                'k'       => $k,
                                'sk'      => $sk,
                                'd'       => $d,
                                'tpModel' => $tpModel,
                                'trendF'  => $trendF,
                                'candleF' => $candleF,
                                'score'   => (float) $prof->composite_score,
                            ];
                        }
                    }
                }
            }

            // Multi-Horizon Verification pada 150 & 500 bar
            usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $topVerifyCount = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === StochasticBacktestService::TIMEFRAME_1D || count($allCandles) >= 450) ? [150, 500] : [150];

            foreach (array_slice($candidates, 0, $topVerifyCount) as $cand) {
                foreach ($extraLookbacks as $lb) {
                    if ($lb === $primaryLookback) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -($lb + 60));
                    if (count($subCandles) < ($cand['k'] + $cand['sk'] + $cand['d'] + 20)) {
                        continue;
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'          => $timeframe,
                        'periodK'            => $cand['k'],
                        'smoothK'            => $cand['sk'],
                        'periodD'            => $cand['d'],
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
            'by_setup'     => $this->getBestBySetupConfig((int) $stock->id, $timeframe),
        ];
    }

    public function refreshBestProfile(int $stockId, int $timeframe): ?StochLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }

        try {
            $profiles = StochLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            StochLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            StochLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;

            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?StochLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            return StochLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return StochLearningProfile[] */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            return StochLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil performa terbaik untuk tiap kombinasi (%K, Smooth, %D) pada 1 saham & timeframe.
     *
     * @return StochLearningProfile[]
     */
    public function getBestBySetupConfig(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = StochLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $grouped = [];
        foreach ($all as $p) {
            $key = $p->period_k . '_' . $p->smooth_k . '_' . $p->period_d;
            if (!isset($grouped[$key])) {
                $grouped[$key] = $p;
            }
        }
        return array_slice(array_values($grouped), 0, 12);
    }

    /**
     * Ringkasan setup terbaik di seluruh timeframe (1H, 2H, 4H, 1D).
     *
     * @return array<int, StochLearningProfile|null>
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
     * Peta [stock_id => ['period_k', 'smooth_k', 'period_d', 'tp_model', 'tp_meta']] untuk scanAll() useLearned.
     *
     * @return array<int, array{period_k: int, smooth_k: int, period_d: int, tp_model: string, tp_meta: array}>
     */
    public function getLearnedOverrideMap(int $timeframe): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe);
        $map = [];
        foreach ($profiles as $stockId => $p) {
            $rawMeta = !empty($p['tested_meta']) ? json_decode((string) $p['tested_meta'], true) : null;
            $tpMeta = is_array($rawMeta['tp_stats'] ?? null) ? $rawMeta['tp_stats'] : [];
            $tpMeta['certainty_score'] = (float) ($p['certainty_score'] ?? ($tpMeta['certainty_score'] ?? 0.0));
            $map[$stockId] = [
                'period_k' => (int) $p['period_k'],
                'smooth_k' => (int) $p['smooth_k'],
                'period_d' => (int) $p['period_d'],
                'tp_model' => (string) ($p['tp_model'] ?? 'standard'),
                'tp_meta'  => $tpMeta,
            ];
        }
        return $map;
    }

    /**
     * Peta [stock_id => array] info profil terbaik per saham pada 1 timeframe.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLearnedProfileMap(int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $rows = StochLearningProfile::find()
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

    public function calculateCertaintyScore(array $m): float
    {
        return BacktestMetricsHelper::calculateCertaintyScore($m);
    }

    public function calculateCompositeScore(array $m): float
    {
        return BacktestMetricsHelper::calculateCompositeScore($m);
    }
}
