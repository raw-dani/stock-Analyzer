<?php

declare(strict_types=1);

namespace app\services;

use app\models\AccBacktestTrial;
use app\models\AccLearningProfile;
use app\models\Stock;
use Yii;

/**
 * AccLearningService
 *
 * Mesin Adaptive Parameter Learning & TP Calibration untuk Volume & Accumulation Scanner:
 * - Menguji kombinasi `rvol_thresh` (1.2x - 2.5x), `cmf_thresh` (0.00 - 0.15), `persistence_days` (1 - 5 hari),
 *   `tp_model` (`tight`, `balanced`, `atr_smart`, `adaptive`, `standard`), dan `trend_filter`
 * - Multi-horizon verification (`150 / 300 / 500` bar) pada kandidat teratas untuk menjamin konsistensi Out-of-Sample
 * - Menghitung Certainty Score kumulatif (0-100%), menyimpan kuantil MFE (`mfe_p35/p60/p80`),
 *   dan memasok peta override optimal untuk Scanner Index & kalibrasi live TP1/TP2/TP3.
 */
final class AccLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var float[] */
    private const QUICK_RVOLS = [1.2, 1.5, 2.0, 2.5];

    /** @var float[] */
    private const QUICK_CMFS = [0.02, 0.08];

    /** @var int[] */
    private const QUICK_PERSISTENCE = [1, 2, 3];

    /** @var float[] */
    private const DEEP_RVOLS = [1.1, 1.4, 1.8, 2.2, 2.6];

    /** @var float[] */
    private const DEEP_CMFS = [0.00, 0.05, 0.10, 0.15];

    /** @var int[] */
    private const DEEP_PERSISTENCE = [1, 2, 3, 5];

    private AccumulationBacktestService $backtestService;

    public function __construct(?AccumulationBacktestService $backtestService = null)
    {
        $this->backtestService = $backtestService ?? new AccumulationBacktestService();
    }

    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [AccLearningProfile::tableName(), AccBacktestTrial::tableName()],
            '@app/migrations/m261129_175000_create_acc_learning_tables.php',
            'm261129_175000_create_acc_learning_tables'
        );
    }

    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = AccBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?AccLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params          = $backtestResult['params'] ?? [];
        $timeframe       = (int) ($params['timeframe'] ?? AccumulationBacktestService::TIMEFRAME_1D);
        $rvolThresh      = round((float) ($params['rvolThreshold'] ?? 1.5), 2);
        $cmfThresh       = round((float) ($params['cmfThreshold'] ?? 0.05), 2);
        $persistenceDays = max(1, (int) ($params['persistenceDays'] ?? 2));
        $tpModel         = (string) ($params['tpModel'] ?? 'balanced');
        $trendFilter     = !empty($params['trendFilter']) ? 1 : 0;

        $now = time();
        $profile = AccLearningProfile::findOne([
            'stock_id'         => (int) $stock->id,
            'timeframe'        => $timeframe,
            'rvol_thresh'      => $rvolThresh,
            'cmf_thresh'       => $cmfThresh,
            'persistence_days' => $persistenceDays,
            'tp_model'         => $tpModel,
            'trend_filter'     => $trendFilter,
        ]);

        if ($profile === null) {
            $profile = new AccLearningProfile([
                'stock_id'           => (int) $stock->id,
                'symbol'             => (string) $stock->symbol,
                'timeframe'          => $timeframe,
                'rvol_thresh'        => $rvolThresh,
                'cmf_thresh'         => $cmfThresh,
                'persistence_days'   => $persistenceDays,
                'tp_model'           => $tpModel,
                'trend_filter'       => $trendFilter,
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
            Yii::warning('Failed saving AccLearningProfile: ' . json_encode($profile->errors), __METHOD__);
            return null;
        }

        $trial = new AccBacktestTrial([
            'profile_id'       => (int) $profile->id,
            'stock_id'         => (int) $stock->id,
            'symbol'           => (string) $stock->symbol,
            'timeframe'        => $timeframe,
            'rvol_thresh'      => $rvolThresh,
            'cmf_thresh'       => $cmfThresh,
            'persistence_days' => $persistenceDays,
            'tp_model'         => $tpModel,
            'trend_filter'     => $trendFilter,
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
     * Pencarian otomatis setup Akumulasi & Volume terbaik per saham & timeframe.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database Accumulation Learning belum tersedia.',
            ];
        }

        $t0          = microtime(true);
        $mode        = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLook = (int) ($options['lookbackCandles'] ?? 300);
        $feePct      = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $source      = (string) ($options['source'] ?? AccBacktestTrial::SOURCE_LEARNING);

        if ($mode === self::MODE_DEEP) {
            $rvols        = self::DEEP_RVOLS;
            $cmfs         = self::DEEP_CMFS;
            $persistences = self::DEEP_PERSISTENCE;
            $trendOpts    = [1, 0];
        } else {
            $rvols        = self::QUICK_RVOLS;
            $cmfs         = self::QUICK_CMFS;
            $persistences = self::QUICK_PERSISTENCE;
            $trendOpts    = [1, 0];
        }
        $tpModels = BacktestMetricsHelper::getTpModelNames();

        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLook + 80, 580) : max($primaryLook + 80, 420);
        [$allCandles, $approx] = $this->backtestService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback, 40);

        if (count($allCandles) < 40) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . AccumulationBacktestService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk Accumulation learning.',
            ];
        }

        $primarySlice = array_slice($allCandles, -($primaryLook + 65));
        $primaryPrep  = $this->backtestService->preprocessBars($primarySlice);
        $candidates   = [];
        $testedCount  = 0;

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($rvols as $rvol) {
                foreach ($cmfs as $cmf) {
                    foreach ($persistences as $pers) {
                        foreach ($tpModels as $tpModel) {
                            foreach ($trendOpts as $tf) {
                                $bt = $this->backtestService->runStockBacktest($stock, [
                                    'timeframe'       => $timeframe,
                                    'rvolThreshold'   => $rvol,
                                    'cmfThreshold'    => $cmf,
                                    'persistenceDays' => $pers,
                                    'netBuyLookback'  => max(3, $pers + 2),
                                    'obvSlopePeriod'  => 10,
                                    'accWindow'       => 10,
                                    'lookbackCandles' => $primaryLook,
                                    'feePct'          => $feePct,
                                    'slippagePct'     => $slippagePct,
                                    'trendFilter'     => (bool) $tf,
                                    'tpModel'         => $tpModel,
                                    'candles'         => $primarySlice,
                                    'preprocessed'    => $primaryPrep,
                                    'approximated'    => $approx,
                                ]);
                                $testedCount++;
                                if (empty($bt['success']) || (int) ($bt['combined']['total_signals'] ?? 0) === 0) {
                                    continue;
                                }
                                $prof = $this->recordBacktestResult($stock, $bt, $source, false);
                                if ($prof !== null) {
                                    $candidates[] = [
                                        'rvol'    => $rvol,
                                        'cmf'     => $cmf,
                                        'pers'    => $pers,
                                        'tpModel' => $tpModel,
                                        'tf'      => $tf,
                                        'score'   => (float) $prof->composite_score,
                                    ];
                                }
                            }
                        }
                    }
                }
            }

            // Multi-Horizon Verification pada 150 & 500 bar
            usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $topCount       = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === AccumulationBacktestService::TIMEFRAME_1D || count($allCandles) >= 450) ? [150, 500] : [150];

            $preppedByLb = [];
            foreach (array_slice($candidates, 0, $topCount) as $cand) {
                foreach ($extraLookbacks as $hLb) {
                    if ($hLb === $primaryLook || count($allCandles) < 40) {
                        continue;
                    }
                    if (!isset($preppedByLb[$hLb])) {
                        $sub = array_slice($allCandles, -($hLb + 60));
                        $preppedByLb[$hLb] = [$sub, $this->backtestService->preprocessBars($sub)];
                    }
                    [$subCandles, $subPrep] = $preppedByLb[$hLb];
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'       => $timeframe,
                        'rvolThreshold'   => $cand['rvol'],
                        'cmfThreshold'    => $cand['cmf'],
                        'persistenceDays' => $cand['pers'],
                        'netBuyLookback'  => max(3, $cand['pers'] + 2),
                        'obvSlopePeriod'  => 10,
                        'accWindow'       => 10,
                        'lookbackCandles' => $hLb,
                        'feePct'          => $feePct,
                        'slippagePct'     => $slippagePct,
                        'trendFilter'     => (bool) $cand['tf'],
                        'tpModel'         => $cand['tpModel'],
                        'candles'         => $subCandles,
                        'preprocessed'    => $subPrep,
                        'approximated'    => $approx,
                    ]);
                    $testedCount++;
                    if (!empty($btExtra['success']) && (int) ($btExtra['combined']['total_signals'] ?? 0) > 0) {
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

    public function refreshBestProfile(int $stockId, int $timeframe): ?AccLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            $profiles = AccLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            AccLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            AccLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;
            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?AccLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            return AccLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return AccLearningProfile[] */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            return AccLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return AccLearningProfile[] */
    public function getBestBySetupConfig(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = AccLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $grouped = [];
        foreach ($all as $p) {
            $key = sprintf('%.2f_%.2f_%d', (float) $p->rvol_thresh, (float) $p->cmf_thresh, (int) $p->persistence_days);
            if (!isset($grouped[$key])) {
                $grouped[$key] = $p;
            }
        }
        return array_slice(array_values($grouped), 0, 12);
    }

    /** @return array<int, AccLearningProfile|null> */
    public function getCrossTimeframeSummary(int $stockId): array
    {
        $out = [];
        foreach ([1, 2, 4, 24] as $tf) {
            $out[$tf] = $this->getBestSetup($stockId, $tf);
        }
        return $out;
    }

    /**
     * Peta override [stock_id => ['rvol_thresh', 'cmf_thresh', 'persistence_days', 'tp_model', 'trend_filter', 'tp_meta']].
     *
     * @return array<int, array{rvol_thresh: float, cmf_thresh: float, persistence_days: int, tp_model: string, trend_filter: int, tp_meta: array}>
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
                'rvol_thresh'      => (float) $p['rvol_thresh'],
                'cmf_thresh'       => (float) $p['cmf_thresh'],
                'persistence_days' => (int) $p['persistence_days'],
                'tp_model'         => (string) ($p['tp_model'] ?? 'balanced'),
                'trend_filter'     => (int) ($p['trend_filter'] ?? 1),
                'tp_meta'          => $tpMeta,
            ];
        }
        return $map;
    }

    /** @return array<int, array<string, mixed>> */
    public function getLearnedProfileMap(int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $rows = AccLearningProfile::find()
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
