<?php

declare(strict_types=1);

namespace app\services;

use app\models\BbBacktestTrial;
use app\models\BbLearningProfile;
use app\models\Stock;
use Yii;

/**
 * BbLearningService
 *
 * Mesin pembelajaran adaptif & memori historis untuk strategi Bollinger Bands per saham dan timeframe:
 * - Menguji berbagai kombinasi BB Period (10..30), StdDev Multiplier (1.5..2.5), TP Model, dan Filter Guard
 * - Memvalidasi setup secara multi-horizon (150 / 300 / 500 bar) untuk memastikan konsistensi Out-of-Sample
 * - Menghitung Tingkat Kepastian Statistik (Certainty Score 0-100%) & Composite Score (anti-posisi menggantung)
 * - Menyediakan peta override optimal untuk Scanner Index (useLearned=1) & kalibrasi TP1/TP2/TP3 live.
 */
final class BbLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var array<int, array{0: int, 1: float}> */
    private const QUICK_CONFIGS = [
        [14, 1.8],
        [14, 2.0],
        [20, 1.8],
        [20, 2.0],
        [20, 2.2],
        [25, 2.0],
    ];

    /** @var int[] */
    private const DEEP_PERIODS = [10, 14, 18, 20, 25];

    /** @var float[] */
    private const DEEP_MULTIPLIERS = [1.5, 1.8, 2.0, 2.5];

    private BbBacktestService $backtestService;
    private BollingerBandService $bbService;

    public function __construct(
        ?BbBacktestService $backtestService = null,
        ?BollingerBandService $bbService = null
    ) {
        $this->backtestService = $backtestService ?? new BbBacktestService();
        $this->bbService = $bbService ?? new BollingerBandService();
    }

    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [BbLearningProfile::tableName(), BbBacktestTrial::tableName()],
            '@app/migrations/m261129_123000_create_bb_learning_tables.php',
            'm261129_123000_create_bb_learning_tables'
        );
    }

    /**
     * Rekam satu hasil backtest Bollinger Bands ke dalam profil pembelajaran & log trial.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = BbBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?BbLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params        = $backtestResult['params'] ?? [];
        $timeframe     = (int) ($params['timeframe'] ?? BbBacktestService::TIMEFRAME_1D);
        $bbPeriod      = (int) ($params['bbPeriod'] ?? 20);
        $bbMultiplier  = number_format(round((float) ($params['bbMultiplier'] ?? 2.0), 2), 2, '.', '');
        $tpModel       = (string) ($params['tpModel'] ?? 'standard');
        $trendFilter   = !empty($params['trendFilter']) ? 1 : 0;
        $confirmFilter = !empty($params['confirmFilter']) ? 1 : 0;

        $now = time();
        $profile = BbLearningProfile::findOne([
            'stock_id'       => (int) $stock->id,
            'timeframe'      => $timeframe,
            'bb_period'      => $bbPeriod,
            'bb_multiplier'  => $bbMultiplier,
            'tp_model'       => $tpModel,
            'trend_filter'   => $trendFilter,
            'confirm_filter' => $confirmFilter,
        ]);

        if ($profile === null) {
            $profile = new BbLearningProfile();
            $profile->stock_id       = (int) $stock->id;
            $profile->symbol         = (string) $stock->symbol;
            $profile->timeframe      = $timeframe;
            $profile->bb_period      = $bbPeriod;
            $profile->bb_multiplier  = (float) $bbMultiplier;
            $profile->tp_model       = $tpModel;
            $profile->trend_filter   = $trendFilter;
            $profile->confirm_filter = $confirmFilter;
            $profile->backtest_count = 0;
            $profile->is_best        = 0;
        }

        BacktestMetricsHelper::applyBacktestToProfile($profile, $backtestResult, $source, $now);
        $profile->save(false);

        $trial = new BbBacktestTrial();
        $trial->profile_id     = (int) $profile->id;
        $trial->stock_id       = (int) $stock->id;
        $trial->symbol         = (string) $stock->symbol;
        $trial->timeframe      = $timeframe;
        $trial->bb_period      = $bbPeriod;
        $trial->bb_multiplier  = (float) $bbMultiplier;
        $trial->tp_model       = $tpModel;
        $trial->trend_filter   = $trendFilter;
        $trial->confirm_filter = $confirmFilter;
        BacktestMetricsHelper::populateTrialFromBacktest($trial, $backtestResult, $source, $now);
        $trial->save(false);

        if ($refreshBest) {
            $this->refreshBestProfile((int) $stock->id, $timeframe);
            $profile->refresh();
        }

        return $profile;
    }

    /**
     * Jalankan proses Auto-Learning Bollinger Bands untuk 1 saham pada 1 timeframe.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database BB Learning belum tersedia.',
            ];
        }

        $t0 = microtime(true);
        $mode = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLookback = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $source = (string) ($options['source'] ?? BbBacktestTrial::SOURCE_LEARNING);

        if ($mode === self::MODE_DEEP) {
            $configs = [];
            foreach (self::DEEP_PERIODS as $p) {
                foreach (self::DEEP_MULTIPLIERS as $m) {
                    $configs[] = [$p, $m];
                }
            }
            $filterCombos = [[1, 1], [1, 0], [0, 1], [0, 0]];
        } else {
            $configs = self::QUICK_CONFIGS;
            $filterCombos = [[1, 1], [1, 0]];
        }
        $tpModels = BacktestMetricsHelper::getTpModelNames();

        // Muat candle sekali saja dengan ruang warm-up cukup hingga horizon 500 bar
        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLookback + 110, 620) : max($primaryLookback + 110, 460);
        [$allCandles, $approx] = $this->bbService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback, 35);

        if (count($allCandles) < 40) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . BollingerBandService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk learning Bollinger Bands.',
            ];
        }

        $primarySlice = array_slice($allCandles, -($primaryLookback + 100));
        $candidates = [];
        $testedCount = 0;

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($configs as [$bbPeriod, $bbMult]) {
                if (count($primarySlice) < $bbPeriod + 25) {
                    continue;
                }
                foreach ($tpModels as $tpModel) {
                    foreach ($filterCombos as [$trendF, $confirmF]) {
                        $bt = $this->backtestService->runStockBacktest($stock, [
                            'timeframe'       => $timeframe,
                            'bbPeriod'        => $bbPeriod,
                            'bbMultiplier'    => $bbMult,
                            'lookbackCandles' => $primaryLookback,
                            'feePct'          => $feePct,
                            'slippagePct'     => $slippagePct,
                            'trendFilter'     => (bool) $trendF,
                            'confirmFilter'   => (bool) $confirmF,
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
                                'bbPeriod'      => $bbPeriod,
                                'bbMultiplier'  => $bbMult,
                                'tpModel'       => $tpModel,
                                'trendF'        => $trendF,
                                'confirmF'      => $confirmF,
                                'score'         => (float) $prof->composite_score,
                            ];
                        }
                    }
                }
            }

            // Multi-Horizon Verification untuk kandidat terbaik di 150 & 500 bar
            usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $topVerifyCount = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === BbBacktestService::TIMEFRAME_1D || count($allCandles) >= 450) ? [150, 500] : [150];

            foreach (array_slice($candidates, 0, $topVerifyCount) as $cand) {
                foreach ($extraLookbacks as $lb) {
                    if ($lb === $primaryLookback) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -($lb + $cand['bbPeriod'] + 60));
                    if (count($subCandles) < $cand['bbPeriod'] + 25) {
                        continue;
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'       => $timeframe,
                        'bbPeriod'        => $cand['bbPeriod'],
                        'bbMultiplier'    => $cand['bbMultiplier'],
                        'lookbackCandles' => $lb,
                        'feePct'          => $feePct,
                        'slippagePct'     => $slippagePct,
                        'trendFilter'     => (bool) $cand['trendF'],
                        'confirmFilter'   => (bool) $cand['confirmF'],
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

    public function refreshBestProfile(int $stockId, int $timeframe): ?BbLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }

        try {
            $profiles = BbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            BbLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            BbLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;

            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?BbLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            return BbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return BbLearningProfile[] */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            return BbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil performa terbaik untuk setiap pasangan (bb_period + bb_multiplier) pada 1 saham & timeframe.
     *
     * @return BbLearningProfile[]
     */
    public function getBestBySetupConfig(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = BbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $grouped = [];
        foreach ($all as $p) {
            $key = (int) $p->bb_period . '_' . number_format((float) $p->bb_multiplier, 2, '.', '');
            if (!isset($grouped[$key])) {
                $grouped[$key] = $p;
            }
        }
        return array_slice(array_values($grouped), 0, 12);
    }

    /**
     * Ringkasan setup terbaik di seluruh timeframe (1H, 2H, 4H, 1D).
     *
     * @return array<int, BbLearningProfile|null>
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
     * Peta [stock_id => ['bb_period', 'bb_multiplier', 'tp_model', 'tp_meta']] untuk scanAll() useLearned.
     *
     * @return array<int, array{bb_period: int, bb_multiplier: float, tp_model: string, tp_meta: array}>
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
                'bb_period'     => (int) $p['bb_period'],
                'bb_multiplier' => (float) $p['bb_multiplier'],
                'tp_model'      => (string) ($p['tp_model'] ?? 'standard'),
                'tp_meta'       => $tpMeta,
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
            $rows = BbLearningProfile::find()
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
