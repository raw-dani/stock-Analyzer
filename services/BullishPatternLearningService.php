<?php

declare(strict_types=1);

namespace app\services;

use app\models\BpBacktestTrial;
use app\models\BpLearningProfile;
use app\models\Stock;
use Yii;

/**
 * BullishPatternLearningService
 *
 * Mesin pembelajaran adaptif & memori historis untuk strategi 5 Pola Bullish:
 * - Menguji kombinasi Fokus Pola (ALL / Cup & Handle / Flag / Pennant / Rectangle / Ascending Triangle),
 *   Entry Mode (Breakout, Early Bounce, Semua), Model Target TP (6 model), dan Filter Guard.
 * - Menggunakan 1 kali precomputed pattern cache agar evaluasi puluhan setup berjalan sangat cepat.
 * - Verifikasi multi-horizon (150 / 300 / 500 bar) untuk kepastian statistik Out-of-Sample.
 * - Menyediakan override Scanner Index (useLearned=1) dan kalibrasi Live TP1/TP2/TP3.
 */
final class BullishPatternLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var string[] */
    private const QUICK_PATTERN_FOCUS = [
        BullishPatternService::PATTERN_ALL,
        BullishPatternService::PATTERN_BULLISH_FLAG,
        BullishPatternService::PATTERN_BULLISH_RECTANGLE,
        BullishPatternService::PATTERN_ASCENDING_TRIANGLE,
    ];

    /** @var string[] */
    private const DEEP_PATTERN_FOCUS = [
        BullishPatternService::PATTERN_ALL,
        BullishPatternService::PATTERN_CUP_AND_HANDLE,
        BullishPatternService::PATTERN_BULLISH_FLAG,
        BullishPatternService::PATTERN_BULLISH_PENNANT,
        BullishPatternService::PATTERN_BULLISH_RECTANGLE,
        BullishPatternService::PATTERN_ASCENDING_TRIANGLE,
    ];

    private BullishPatternBacktestService $backtestService;
    private BullishPatternService $bpService;

    public function __construct(
        ?BullishPatternBacktestService $backtestService = null,
        ?BullishPatternService $bpService = null
    ) {
        $this->bpService = $bpService ?? new BullishPatternService();
        $this->backtestService = $backtestService ?? new BullishPatternBacktestService($this->bpService);
    }

    /**
     * Pastikan tabel Bullish Pattern Learning tersedia (auto-provision bila migrasi belum dijalankan).
     */
    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [BpLearningProfile::tableName(), BpBacktestTrial::tableName()],
            '@app/migrations/m261130_143000_create_bp_learning_tables.php',
            'm261130_143000_create_bp_learning_tables'
        );
    }

    /**
     * Rekam satu hasil backtest Bullish Pattern ke dalam profil pembelajaran & log trial.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = BpBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?BpLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params       = $backtestResult['params'] ?? [];
        $timeframe    = BullishPatternService::normalizeTimeframe((int) ($params['timeframe'] ?? BullishPatternBacktestService::TIMEFRAME_1D));
        $patternType  = (string) ($params['patternType'] ?? BullishPatternService::PATTERN_ALL);
        $entryMode    = (string) ($params['entryMode'] ?? BullishPatternBacktestService::MODE_BREAKOUT);
        $tpModel      = (string) ($params['tpModel'] ?? BullishPatternBacktestService::TP_MODEL_MEASURED);
        $trendFilter  = !empty($params['trendFilter']) ? 1 : 0;
        $volumeFilter = !empty($params['volumeFilter']) ? 1 : 0;
        $trailingSl   = !empty($params['trailingSl']) ? 1 : 0;

        $now = time();
        $profile = BpLearningProfile::findOne([
            'stock_id'      => (int) $stock->id,
            'timeframe'     => $timeframe,
            'pattern_type'  => $patternType,
            'entry_mode'    => $entryMode,
            'tp_model'      => $tpModel,
            'trend_filter'  => $trendFilter,
            'volume_filter' => $volumeFilter,
            'trailing_sl'   => $trailingSl,
        ]);

        if ($profile === null) {
            $profile = new BpLearningProfile();
            $profile->stock_id       = (int) $stock->id;
            $profile->symbol         = (string) $stock->symbol;
            $profile->timeframe      = $timeframe;
            $profile->pattern_type   = $patternType;
            $profile->entry_mode     = $entryMode;
            $profile->tp_model       = $tpModel;
            $profile->trend_filter   = $trendFilter;
            $profile->volume_filter  = $volumeFilter;
            $profile->trailing_sl    = $trailingSl;
            $profile->backtest_count = 0;
            $profile->is_best        = 0;
        }

        BacktestMetricsHelper::applyBacktestToProfile($profile, $backtestResult, $source, $now);
        $profile->save(false);

        $trial = new BpBacktestTrial();
        $trial->profile_id    = (int) $profile->id;
        $trial->stock_id      = (int) $stock->id;
        $trial->symbol        = (string) $stock->symbol;
        $trial->timeframe     = $timeframe;
        $trial->pattern_type  = $patternType;
        $trial->entry_mode    = $entryMode;
        $trial->tp_model      = $tpModel;
        $trial->trend_filter  = $trendFilter;
        $trial->volume_filter = $volumeFilter;
        $trial->trailing_sl   = $trailingSl;
        BacktestMetricsHelper::populateTrialFromBacktest($trial, $backtestResult, $source, $now);
        $trial->save(false);

        if ($refreshBest) {
            $this->refreshBestProfile((int) $stock->id, $timeframe);
            $profile->refresh();
        }

        return $profile;
    }

    /**
     * Jalankan proses Auto-Learning Bullish Pattern untuk menemukan kombinasi
     * Fokus Pola, Entry Mode, TP Model, dan Filter Guard paling menguntungkan.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database Bullish Pattern Learning belum tersedia.',
            ];
        }

        $timeframe = BullishPatternService::normalizeTimeframe($timeframe);
        $t0 = microtime(true);
        $mode = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLookback = (int) ($options['lookbackCandles'] ?? 300);
        $requestedPattern = (string) ($options['patternType'] ?? BullishPatternService::PATTERN_ALL);
        if (!array_key_exists($requestedPattern, BullishPatternService::getPatternTypes())) {
            $requestedPattern = BullishPatternService::PATTERN_ALL;
        }
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $minRr = (float) ($options['minRr'] ?? 1.20);
        $maxBreakoutZone = (float) ($options['maxBreakoutZone'] ?? 3.0);
        $source = (string) ($options['source'] ?? BpBacktestTrial::SOURCE_LEARNING);

        if ($requestedPattern === BullishPatternService::PATTERN_ALL) {
            $patternFocuses = ($mode === self::MODE_DEEP) ? self::DEEP_PATTERN_FOCUS : self::QUICK_PATTERN_FOCUS;
        } else {
            $patternFocuses = [$requestedPattern];
        }

        $entryModes = ($mode === self::MODE_DEEP)
            ? [BullishPatternBacktestService::MODE_BREAKOUT, BullishPatternBacktestService::MODE_ALL, BullishPatternBacktestService::MODE_EARLY]
            : [BullishPatternBacktestService::MODE_BREAKOUT, BullishPatternBacktestService::MODE_ALL];
        $tpModels = BullishPatternBacktestService::getTpModelNames();
        $filterCombos = ($mode === self::MODE_DEEP)
            ? [[1, 1], [1, 0], [0, 1], [0, 0]]
            : [[1, 1], [1, 0]];

        // Muat candle sekali hingga 500 bar untuk verifikasi multi-horizon
        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLookback, 500) : max($primaryLookback, 400);
        [$allCandles, $approx] = $this->bpService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback);

        if (count($allCandles) < 45) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . BullishPatternService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk learning Bullish Pattern (butuh minimal 45 bar).',
            ];
        }

        $primaryCandles = array_slice($allCandles, -$primaryLookback);
        $primaryCache = $this->backtestService->buildPatternCache($primaryCandles);

        $candidates = [];
        $testedCount = 0;

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($patternFocuses as $focusPat) {
                foreach ($filterCombos as [$trendF, $volF]) {
                    foreach ($entryModes as $entryMode) {
                        foreach ($tpModels as $tpModel) {
                            $bt = $this->backtestService->runStockBacktest($stock, [
                                'timeframe'           => $timeframe,
                                'lookbackCandles'     => $primaryLookback,
                                'patternType'         => $focusPat,
                                'feePct'              => $feePct,
                                'slippagePct'         => $slippagePct,
                                'entryMode'           => $entryMode,
                                'tpModel'             => $tpModel,
                                'trendFilter'         => (bool) $trendF,
                                'volumeFilter'        => (bool) $volF,
                                'trailingSl'          => true,
                                'minRr'               => $minRr,
                                'maxBreakoutZone'     => $maxBreakoutZone,
                                'candles'             => $primaryCandles,
                                'approximated'        => $approx,
                                'precomputedPatterns' => $primaryCache,
                            ]);
                            $testedCount++;
                            if (empty($bt['success'])) {
                                continue;
                            }
                            $prof = $this->recordBacktestResult($stock, $bt, $source, false);
                            if ($prof !== null) {
                                $candidates[] = [
                                    'profile'     => $prof,
                                    'patternType' => $focusPat,
                                    'entryMode'   => $entryMode,
                                    'tpModel'     => $tpModel,
                                    'trendF'      => $trendF,
                                    'volF'        => $volF,
                                    'score'       => (float) $prof->composite_score,
                                    'trades'      => (int) $prof->total_trades,
                                ];
                            }
                        }
                    }
                }
            }

            // Verifikasi Multi-Horizon (150 & 500 bar) untuk kandidat teratas
            $validCandidates = array_values(array_filter($candidates, fn ($c) => $c['trades'] > 0));
            if (empty($validCandidates)) {
                $validCandidates = $candidates;
            }
            usort($validCandidates, fn ($a, $b) => $b['score'] <=> $a['score']);

            $topVerifyCount = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === BullishPatternBacktestService::TIMEFRAME_1D || count($allCandles) >= 400) ? [150, 500] : [150];
            $horizonCaches = [];

            foreach (array_slice($validCandidates, 0, $topVerifyCount) as $cand) {
                foreach ($extraLookbacks as $lb) {
                    if ($lb === $primaryLookback || count($allCandles) < min($lb, 120)) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -$lb);
                    if (count($subCandles) < 45) {
                        continue;
                    }
                    if (!isset($horizonCaches[$lb])) {
                        $horizonCaches[$lb] = $this->backtestService->buildPatternCache($subCandles);
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'           => $timeframe,
                        'lookbackCandles'     => $lb,
                        'patternType'         => $cand['patternType'],
                        'feePct'              => $feePct,
                        'slippagePct'         => $slippagePct,
                        'entryMode'           => $cand['entryMode'],
                        'tpModel'             => $cand['tpModel'],
                        'trendFilter'         => (bool) $cand['trendF'],
                        'volumeFilter'        => (bool) $cand['volF'],
                        'trailingSl'          => true,
                        'minRr'               => $minRr,
                        'maxBreakoutZone'     => $maxBreakoutZone,
                        'candles'             => $subCandles,
                        'approximated'        => $approx,
                        'precomputedPatterns' => $horizonCaches[$lb],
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
            'pattern_type' => $requestedPattern,
            'mode'         => $mode,
            'tested_count' => $testedCount,
            'elapsed_ms'   => $elapsedMs,
            'best_profile' => $bestProfile,
            'leaderboard'  => $this->getLeaderboard((int) $stock->id, $timeframe, 15, $requestedPattern),
            'by_pattern'   => $this->getBestByPatternType((int) $stock->id, $timeframe),
            'by_tp_model'  => $this->getBestByTpModel((int) $stock->id, $timeframe, $requestedPattern),
        ];
    }

    /**
     * Tandai 1 profil pemenang terbaik (is_best = 1) untuk pasangan (stock_id, timeframe).
     */
    public function refreshBestProfile(int $stockId, int $timeframe): ?BpLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        $timeframe = BullishPatternService::normalizeTimeframe($timeframe);
        try {
            $profiles = BpLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            BpLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            BpLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;

            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe, string $patternType = BullishPatternService::PATTERN_ALL): ?BpLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        $timeframe = BullishPatternService::normalizeTimeframe($timeframe);
        try {
            if ($patternType !== BullishPatternService::PATTERN_ALL) {
                $specific = BpLearningProfile::find()
                    ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'pattern_type' => $patternType])
                    ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC])
                    ->one();
                if ($specific !== null) {
                    return $specific;
                }
            }
            return BpLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return BpLearningProfile[]
     */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15, string $patternType = BullishPatternService::PATTERN_ALL): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = BullishPatternService::normalizeTimeframe($timeframe);
        try {
            $q = BpLearningProfile::find()->where(['stock_id' => $stockId, 'timeframe' => $timeframe]);
            if ($patternType !== BullishPatternService::PATTERN_ALL) {
                $q->andWhere(['pattern_type' => $patternType]);
            }
            return $q
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil performa terbaik untuk tiap jenis Fokus Pola Bullish (ALL, Cup & Handle, Flag, Pennant, Rectangle, Triangle).
     *
     * @return BpLearningProfile[]
     */
    public function getBestByPatternType(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = BullishPatternService::normalizeTimeframe($timeframe);
        try {
            $all = BpLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $byPat = [];
        foreach ($all as $p) {
            $k = (string) $p->pattern_type;
            if (!isset($byPat[$k])) {
                $byPat[$k] = $p;
            }
        }
        return array_values($byPat);
    }

    /**
     * Ambil performa terbaik untuk tiap model Take Profit (Learning TP Comparison).
     *
     * @return BpLearningProfile[]
     */
    public function getBestByTpModel(int $stockId, int $timeframe, string $patternType = BullishPatternService::PATTERN_ALL): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = BullishPatternService::normalizeTimeframe($timeframe);
        try {
            $q = BpLearningProfile::find()->where(['stock_id' => $stockId, 'timeframe' => $timeframe]);
            if ($patternType !== BullishPatternService::PATTERN_ALL) {
                $q->andWhere(['pattern_type' => $patternType]);
            }
            $all = $q->orderBy(['composite_score' => SORT_DESC])->all();
        } catch (\Throwable $e) {
            return [];
        }

        $byTp = [];
        foreach ($all as $p) {
            $m = (string) $p->tp_model;
            if (!isset($byTp[$m])) {
                $byTp[$m] = $p;
            }
        }
        return array_values($byTp);
    }

    /**
     * Ringkasan setup terbaik di seluruh timeframe (1H, 2H, 4H, 1D=0) untuk 1 saham.
     *
     * @return array<int, BpLearningProfile|null>
     */
    public function getCrossTimeframeSummary(int $stockId, string $patternType = BullishPatternService::PATTERN_ALL): array
    {
        $out = [];
        foreach ([
            BullishPatternService::TIMEFRAME_1H,
            BullishPatternService::TIMEFRAME_2H,
            BullishPatternService::TIMEFRAME_4H,
            BullishPatternService::TIMEFRAME_1D,
        ] as $tf) {
            $out[$tf] = $this->getBestSetup($stockId, $tf, $patternType);
        }
        return $out;
    }

    /**
     * Peta [stock_id => ['pattern_type', 'entry_mode']] untuk scanner useLearned=1.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLearnedConfigMap(int $timeframe): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe);
        $map = [];
        foreach ($profiles as $stockId => $r) {
            $map[$stockId] = [
                'pattern_type' => (string) ($r['pattern_type'] ?? BullishPatternService::PATTERN_ALL),
                'entry_mode'   => (string) ($r['entry_mode'] ?? 'breakout'),
            ];
        }
        return $map;
    }

    /**
     * Peta [stock_id => ['tp_model', 'tp_meta']] untuk kalibrasi live TP scanner index.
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
                'tp_model' => (string) ($p['tp_model'] ?? BullishPatternBacktestService::TP_MODEL_MEASURED),
                'tp_meta'  => $tpMeta,
            ];
        }
        return $map;
    }

    /**
     * Peta [stock_id => array] info profil terbaik per saham di 1 timeframe.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLearnedProfileMap(int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = BullishPatternService::normalizeTimeframe($timeframe);
        try {
            $rows = BpLearningProfile::find()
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
