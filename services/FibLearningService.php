<?php

declare(strict_types=1);

namespace app\services;

use app\models\FibBacktestTrial;
use app\models\FibLearningProfile;
use app\models\Stock;
use Yii;

/**
 * FibLearningService
 *
 * Mesin Adaptive Parameter Learning & TP Calibration untuk strategi Fibonacci Retracement & Extension:
 * - Menguji kombinasi `swing_lookback` (25–110 bar), `entry_zone` (`golden`, `balanced`, `deep`, `all_bull`),
 *   `tp_model` (`tight`, `balanced`, `atr_smart`, `adaptive`, `standard`), `trend_filter`, dan `confirm_filter`
 * - Multi-horizon verification (`150 / 300 / 500` bar) pada kandidat terbaik untuk konsistensi OOS
 * - Menghitung Certainty Score kumulatif (0–100%), menyimpan distribusi MFE (`mfe_p35/p60/p80`),
 *   dan memasok peta override optimal untuk Scanner Index & Live TP Calibration.
 */
final class FibLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var int[] */
    private const QUICK_LOOKBACKS = [35, 50, 60, 90];

    /** @var string[] */
    private const QUICK_ZONES = [
        FibLearningProfile::ZONE_GOLDEN,
        FibLearningProfile::ZONE_BALANCED,
    ];

    /** @var int[] */
    private const DEEP_LOOKBACKS = [25, 40, 60, 80, 110];

    /** @var string[] */
    private const DEEP_ZONES = [
        FibLearningProfile::ZONE_GOLDEN,
        FibLearningProfile::ZONE_BALANCED,
        FibLearningProfile::ZONE_DEEP,
        FibLearningProfile::ZONE_ALL_BULL,
    ];

    private FibBacktestService $backtestService;
    private FibonacciService $fibService;

    public function __construct(
        ?FibBacktestService $backtestService = null,
        ?FibonacciService $fibService = null
    ) {
        $this->fibService      = $fibService ?? new FibonacciService();
        $this->backtestService = $backtestService ?? new FibBacktestService($this->fibService);
    }

    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [FibLearningProfile::tableName(), FibBacktestTrial::tableName()],
            '@app/migrations/m261129_164000_create_fib_learning_tables.php',
            'm261129_164000_create_fib_learning_tables'
        );
    }

    /**
     * Simpan satu hasil backtest ke `fib_learning_profile` & log `fib_backtest_trial`.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = FibBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?FibLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params        = $backtestResult['params'] ?? [];
        $timeframe     = (int) ($params['timeframe'] ?? FibBacktestService::TIMEFRAME_1D);
        $swingLookback = (int) ($params['swingLookback'] ?? FibonacciService::DEFAULT_LOOKBACK);
        $entryZone     = (string) ($params['entryZone'] ?? FibLearningProfile::ZONE_GOLDEN);
        $tpModel       = (string) ($params['tpModel'] ?? 'balanced');
        $trendFilter   = !empty($params['trendFilter']) ? 1 : 0;
        $confirmFilter = !empty($params['confirmFilter']) ? 1 : 0;

        $now = time();
        $profile = FibLearningProfile::findOne([
            'stock_id'       => (int) $stock->id,
            'timeframe'      => $timeframe,
            'swing_lookback' => $swingLookback,
            'entry_zone'     => $entryZone,
            'tp_model'       => $tpModel,
            'trend_filter'   => $trendFilter,
            'confirm_filter' => $confirmFilter,
        ]);

        if ($profile === null) {
            $profile = new FibLearningProfile([
                'stock_id'           => (int) $stock->id,
                'symbol'             => (string) $stock->symbol,
                'timeframe'          => $timeframe,
                'swing_lookback'     => $swingLookback,
                'entry_zone'         => $entryZone,
                'tp_model'           => $tpModel,
                'trend_filter'       => $trendFilter,
                'confirm_filter'     => $confirmFilter,
                'backtest_count'     => 0,
                'unique_snapshots'   => 0,
                'unique_lookbacks'   => 0,
                'last_lookback_bars' => (int) ($params['lookbackCandles'] ?? 300),
                'is_best'            => 0,
                'created_at'         => $now,
                'updated_at'         => $now,
                'last_tested_at'     => $now,
            ]);
        }

        $profile->updated_at = $now;
        BacktestMetricsHelper::applyBacktestToProfile($profile, $backtestResult, $source, $now);

        if (!$profile->save()) {
            Yii::warning('Failed saving FibLearningProfile: ' . json_encode($profile->errors), __METHOD__);
            return null;
        }

        $trial = new FibBacktestTrial([
            'profile_id'     => (int) $profile->id,
            'stock_id'       => (int) $stock->id,
            'symbol'         => (string) $stock->symbol,
            'timeframe'      => $timeframe,
            'swing_lookback' => $swingLookback,
            'entry_zone'     => $entryZone,
            'tp_model'       => $tpModel,
            'trend_filter'   => $trendFilter,
            'confirm_filter' => $confirmFilter,
        ]);
        BacktestMetricsHelper::populateTrialFromBacktest($trial, $backtestResult, $source, $now);
        $trial->save(false);

        if ($refreshBest) {
            $this->refreshBestProfile((int) $stock->id, $timeframe);
            $profile->refresh();
        }

        return $profile;
    }

    /**
     * Pencarian otomatis setup Fibonacci terbaik & kalibrasi TP per saham & timeframe.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database Fibonacci Learning belum tersedia.',
            ];
        }

        $t0             = microtime(true);
        $mode           = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLook    = (int) ($options['lookbackCandles'] ?? 300);
        $feePct         = (float) ($options['feePct'] ?? 0.30);
        $slippagePct    = (float) ($options['slippagePct'] ?? 0.10);
        $source         = (string) ($options['source'] ?? FibBacktestTrial::SOURCE_LEARNING);

        if ($mode === self::MODE_DEEP) {
            $lookbacks    = self::DEEP_LOOKBACKS;
            $zones        = self::DEEP_ZONES;
            $filterCombos = [[1, 1], [1, 0], [0, 1], [0, 0]];
        } else {
            $lookbacks    = self::QUICK_LOOKBACKS;
            $zones        = self::QUICK_ZONES;
            $filterCombos = [[1, 1], [1, 0]];
        }
        $tpModels = BacktestMetricsHelper::getTpModelNames();

        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLook + 140, 620) : max($primaryLook + 120, 460);
        [$allCandles, $approx] = $this->fibService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback, 40);

        if (count($allCandles) < 40) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . FibonacciService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk Fibonacci learning.',
            ];
        }

        $primarySlice = array_slice($allCandles, -($primaryLook + 115));
        $candidates   = [];
        $testedCount  = 0;

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($lookbacks as $lb) {
                if (count($primarySlice) < ($lb + 10)) {
                    continue;
                }
                foreach ($zones as $zone) {
                    foreach ($tpModels as $tpModel) {
                        foreach ($filterCombos as [$trendF, $confF]) {
                            $bt = $this->backtestService->runStockBacktest($stock, [
                                'timeframe'       => $timeframe,
                                'swingLookback'   => $lb,
                                'entryZone'       => $zone,
                                'lookbackCandles' => $primaryLook,
                                'feePct'          => $feePct,
                                'slippagePct'     => $slippagePct,
                                'trendFilter'     => (bool) $trendF,
                                'confirmFilter'   => (bool) $confF,
                                'tpModel'         => $tpModel,
                                'candles'         => $primarySlice,
                                'approximated'    => $approx,
                            ]);
                            $testedCount++;
                            if (empty($bt['success'])) {
                                continue;
                            }
                            $prof = $this->recordBacktestResult($stock, $bt, $source, false);
                            if ($prof !== null) {
                                $candidates[] = [
                                    'lb'      => $lb,
                                    'zone'    => $zone,
                                    'tpModel' => $tpModel,
                                    'trendF'  => $trendF,
                                    'confF'   => $confF,
                                    'score'   => (float) $prof->composite_score,
                                ];
                            }
                        }
                    }
                }
            }

            // Multi-Horizon Verification pada 150 & 500 bar
            usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $topCount       = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === FibBacktestService::TIMEFRAME_1D || count($allCandles) >= 450) ? [150, 500] : [150];

            foreach (array_slice($candidates, 0, $topCount) as $cand) {
                foreach ($extraLookbacks as $hLb) {
                    if ($hLb === $primaryLook) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -($hLb + 110));
                    if (count($subCandles) < ($cand['lb'] + 10)) {
                        continue;
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'       => $timeframe,
                        'swingLookback'   => $cand['lb'],
                        'entryZone'       => $cand['zone'],
                        'lookbackCandles' => $hLb,
                        'feePct'          => $feePct,
                        'slippagePct'     => $slippagePct,
                        'trendFilter'     => (bool) $cand['trendF'],
                        'confirmFilter'   => (bool) $cand['confF'],
                        'tpModel'         => $cand['tpModel'],
                        'candles'         => $subCandles,
                        'approximated'    => $approx,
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

        return [
            'success'      => true,
            'stock'        => $stock,
            'timeframe'    => $timeframe,
            'mode'         => $mode,
            'tested_count' => $testedCount,
            'elapsed_ms'   => round((microtime(true) - $t0) * 1000, 1),
            'best_profile' => $bestProfile,
            'leaderboard'  => $this->getLeaderboard((int) $stock->id, $timeframe, 15),
            'by_setup'     => $this->getBestBySetupConfig((int) $stock->id, $timeframe),
        ];
    }

    public function refreshBestProfile(int $stockId, int $timeframe): ?FibLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            $profiles = FibLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            FibLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            FibLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;
            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?FibLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            return FibLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return FibLearningProfile[] */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            return FibLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return FibLearningProfile[] */
    public function getBestBySetupConfig(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = FibLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $grouped = [];
        foreach ($all as $p) {
            $key = $p->swing_lookback . '_' . $p->entry_zone;
            if (!isset($grouped[$key])) {
                $grouped[$key] = $p;
            }
        }
        return array_slice(array_values($grouped), 0, 12);
    }

    /** @return array<int, FibLearningProfile|null> */
    public function getCrossTimeframeSummary(int $stockId): array
    {
        $out = [];
        foreach ([1, 2, 4, 24] as $tf) {
            $out[$tf] = $this->getBestSetup($stockId, $tf);
        }
        return $out;
    }

    /**
     * Peta override [stock_id => ['swing_lookback', 'entry_zone', 'tp_model', 'tp_meta']] untuk Scanner & Live Analysis.
     *
     * @return array<int, array{swing_lookback: int, entry_zone: string, tp_model: string, tp_meta: array}>
     */
    public function getLearnedOverrideMap(int $timeframe): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe);
        $map = [];
        foreach ($profiles as $stockId => $p) {
            $rawMeta = !empty($p['tested_meta']) ? json_decode((string) $p['tested_meta'], true) : null;
            $tpMeta  = is_array($rawMeta['tp_stats'] ?? null) ? $rawMeta['tp_stats'] : [];
            $tpMeta['certainty_score'] = (float) ($p['certainty_score'] ?? ($tpMeta['certainty_score'] ?? 0.0));
            $map[$stockId] = [
                'swing_lookback' => (int) $p['swing_lookback'],
                'entry_zone'     => (string) ($p['entry_zone'] ?? FibLearningProfile::ZONE_GOLDEN),
                'tp_model'       => (string) ($p['tp_model'] ?? 'balanced'),
                'tp_meta'        => $tpMeta,
            ];
        }
        return $map;
    }

    /**
     * Peta [stock_id => array] profil terbaik per saham pada 1 timeframe.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLearnedProfileMap(int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $rows = FibLearningProfile::find()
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
