<?php

declare(strict_types=1);

namespace app\services;

use app\models\CandleBacktestTrial;
use app\models\CandleLearningProfile;
use app\models\Stock;
use Yii;

/**
 * CandlestickLearningService
 *
 * Mesin Adaptive Parameter Learning & TP Calibration untuk strategi Candlestick Pattern + Volume:
 * - Menguji kombinasi `pattern_group` (`reversal`, `shakeout_engulf`, `momentum`, `all_bull`), `min_score` (55–82),
 *   `tp_model` (`tight`, `balanced`, `atr_smart`, `adaptive`, `standard`), `trend_filter`, dan `vol_confirm`
 * - Ekstraksi kandidat 5-layer dilakukan ONCE lalu dievaluasi super cepat across seluruh konfigurasi
 * - Multi-horizon verification (`150 / 300 / 500` bar) & penghitungan Certainty Score + MFE TP Calibration
 */
final class CandlestickLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var string[] */
    private const GROUPS = [
        CandleLearningProfile::GROUP_ALL_BULL,
        CandleLearningProfile::GROUP_REVERSAL,
        CandleLearningProfile::GROUP_SHAKEOUT_ENGULF,
        CandleLearningProfile::GROUP_MOMENTUM,
    ];

    /** @var int[] */
    private const QUICK_SCORES = [60, 72];

    /** @var int[] */
    private const DEEP_SCORES = [55, 65, 75, 82];

    private CandlestickBacktestService $backtestService;
    private CandlestickService $candleService;

    public function __construct(
        ?CandlestickBacktestService $backtestService = null,
        ?CandlestickService $candleService = null
    ) {
        $this->candleService   = $candleService ?? new CandlestickService();
        $this->backtestService = $backtestService ?? new CandlestickBacktestService($this->candleService);
    }

    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [CandleLearningProfile::tableName(), CandleBacktestTrial::tableName()],
            '@app/migrations/m261129_172500_create_candle_learning_tables.php',
            'm261129_172500_create_candle_learning_tables'
        );
    }

    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = CandleBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?CandleLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params       = $backtestResult['params'] ?? [];
        $timeframe    = (int) ($params['timeframe'] ?? CandlestickBacktestService::TIMEFRAME_1D);
        $patternGroup = (string) ($params['patternGroup'] ?? CandleLearningProfile::GROUP_ALL_BULL);
        $minScore     = (int) ($params['minScore'] ?? 65);
        $tpModel      = (string) ($params['tpModel'] ?? 'balanced');
        $trendFilter  = !empty($params['trendFilter']) ? 1 : 0;
        $volConfirm   = !empty($params['volConfirm']) ? 1 : 0;

        $now = time();
        $profile = CandleLearningProfile::findOne([
            'stock_id'      => (int) $stock->id,
            'timeframe'     => $timeframe,
            'pattern_group' => $patternGroup,
            'min_score'     => $minScore,
            'tp_model'      => $tpModel,
            'trend_filter'  => $trendFilter,
            'vol_confirm'   => $volConfirm,
        ]);

        if ($profile === null) {
            $profile = new CandleLearningProfile([
                'stock_id'           => (int) $stock->id,
                'symbol'             => (string) $stock->symbol,
                'timeframe'          => $timeframe,
                'pattern_group'      => $patternGroup,
                'min_score'          => $minScore,
                'tp_model'           => $tpModel,
                'trend_filter'       => $trendFilter,
                'vol_confirm'        => $volConfirm,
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
            Yii::warning('Failed saving CandleLearningProfile: ' . json_encode($profile->errors), __METHOD__);
            return null;
        }

        $trial = new CandleBacktestTrial([
            'profile_id'    => (int) $profile->id,
            'stock_id'      => (int) $stock->id,
            'symbol'        => (string) $stock->symbol,
            'timeframe'     => $timeframe,
            'pattern_group' => $patternGroup,
            'min_score'     => $minScore,
            'tp_model'      => $tpModel,
            'trend_filter'  => $trendFilter,
            'vol_confirm'   => $volConfirm,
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
     * Pencarian otomatis setup Candlestick terbaik & kalibrasi TP per saham & timeframe.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database Candlestick Learning belum tersedia.',
            ];
        }

        $t0          = microtime(true);
        $mode        = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLook = (int) ($options['lookbackCandles'] ?? 300);
        $feePct      = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $source      = (string) ($options['source'] ?? CandleBacktestTrial::SOURCE_LEARNING);

        if ($mode === self::MODE_DEEP) {
            $scores       = self::DEEP_SCORES;
            $filterCombos = [[1, 1], [1, 0], [0, 1], [0, 0]];
        } else {
            $scores       = self::QUICK_SCORES;
            $filterCombos = [[1, 1], [1, 0]];
        }
        $tpModels = BacktestMetricsHelper::getTpModelNames();

        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLook + 80, 580) : max($primaryLook + 80, 420);
        [$allCandles, $approx] = $this->candleService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback, 40);

        if (count($allCandles) < 40) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . CandlestickService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk Candlestick learning.',
            ];
        }

        $dailyCandles = ($timeframe === CandlestickBacktestService::TIMEFRAME_1D || $approx)
            ? []
            : $this->candleService->dailyCandles((int) $stock->id, 620);

        // Ekstrak kandidat 5-layer ONCE atas $allCandles agar evaluasi lintas horizon & grid sangat cepat
        $allRawCandidates = $this->backtestService->extractRawCandidates(
            $allCandles,
            $timeframe,
            $dailyCandles,
            count($allCandles)
        );

        $candidates  = [];
        $testedCount = 0;

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach (self::GROUPS as $group) {
                foreach ($scores as $minScore) {
                    foreach ($tpModels as $tpModel) {
                        foreach ($filterCombos as [$trendF, $volF]) {
                            $bt = $this->backtestService->runStockBacktest($stock, [
                                'timeframe'       => $timeframe,
                                'patternGroup'    => $group,
                                'minScore'        => $minScore,
                                'lookbackCandles' => $primaryLook,
                                'feePct'          => $feePct,
                                'slippagePct'     => $slippagePct,
                                'trendFilter'     => (bool) $trendF,
                                'volConfirm'      => (bool) $volF,
                                'tpModel'         => $tpModel,
                                'candles'         => $allCandles,
                                'rawCandidates'   => $allRawCandidates,
                                'approximated'    => $approx,
                            ]);
                            $testedCount++;
                            if (empty($bt['success'])) {
                                continue;
                            }
                            $prof = $this->recordBacktestResult($stock, $bt, $source, false);
                            if ($prof !== null) {
                                $candidates[] = [
                                    'group'    => $group,
                                    'minScore' => $minScore,
                                    'tpModel'  => $tpModel,
                                    'trendF'   => $trendF,
                                    'volF'     => $volF,
                                    'score'    => (float) $prof->composite_score,
                                ];
                            }
                        }
                    }
                }
            }

            // Multi-Horizon Verification pada 150 & 500 bar
            usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $topCount       = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === CandlestickBacktestService::TIMEFRAME_1D || count($allCandles) >= 450) ? [150, 500] : [150];

            foreach (array_slice($candidates, 0, $topCount) as $cand) {
                foreach ($extraLookbacks as $hLb) {
                    if ($hLb === $primaryLook || count($allCandles) < 40) {
                        continue;
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'       => $timeframe,
                        'patternGroup'    => $cand['group'],
                        'minScore'        => $cand['minScore'],
                        'lookbackCandles' => $hLb,
                        'feePct'          => $feePct,
                        'slippagePct'     => $slippagePct,
                        'trendFilter'     => (bool) $cand['trendF'],
                        'volConfirm'      => (bool) $cand['volF'],
                        'tpModel'         => $cand['tpModel'],
                        'candles'         => $allCandles,
                        'rawCandidates'   => $allRawCandidates,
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

    public function refreshBestProfile(int $stockId, int $timeframe): ?CandleLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            $profiles = CandleLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            CandleLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            CandleLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;
            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?CandleLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            return CandleLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return CandleLearningProfile[] */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            return CandleLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return CandleLearningProfile[] */
    public function getBestBySetupConfig(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = CandleLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $grouped = [];
        foreach ($all as $p) {
            $key = $p->pattern_group . '_' . $p->min_score;
            if (!isset($grouped[$key])) {
                $grouped[$key] = $p;
            }
        }
        return array_slice(array_values($grouped), 0, 12);
    }

    /** @return array<int, CandleLearningProfile|null> */
    public function getCrossTimeframeSummary(int $stockId): array
    {
        $out = [];
        foreach ([1, 2, 4, 24] as $tf) {
            $out[$tf] = $this->getBestSetup($stockId, $tf);
        }
        return $out;
    }

    /**
     * Peta override [stock_id => ['pattern_group', 'min_score', 'tp_model', 'trend_filter', 'vol_confirm', 'tp_meta']]
     *
     * @return array<int, array{pattern_group: string, min_score: int, tp_model: string, trend_filter: int, vol_confirm: int, tp_meta: array}>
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
                'pattern_group' => (string) $p['pattern_group'],
                'min_score'     => (int) $p['min_score'],
                'tp_model'      => (string) ($p['tp_model'] ?? 'balanced'),
                'trend_filter'  => (int) ($p['trend_filter'] ?? 1),
                'vol_confirm'   => (int) ($p['vol_confirm'] ?? 1),
                'tp_meta'       => $tpMeta,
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
            $rows = CandleLearningProfile::find()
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
