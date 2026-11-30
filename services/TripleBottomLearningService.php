<?php

declare(strict_types=1);

namespace app\services;

use app\models\Stock;
use app\models\TbBacktestTrial;
use app\models\TbLearningProfile;
use Yii;

/**
 * TripleBottomLearningService
 *
 * Mesin pembelajaran adaptif & memori historis untuk strategi Triple Bottom,
 * Inverted Head & Shoulders, dan Shakeout Low per saham & timeframe:
 * - Menguji kombinasi Toleransi 3 Lembah (%), Entry Mode, TP Model, dan Filter Guard.
 * - Menggunakan precomputed pattern cache agar evaluasi puluhan setup cepat.
 * - Verifikasi multi-horizon (150 / 300 / 500 bar) untuk kepastian statistik Out-of-Sample.
 * - Menyediakan override Scanner Index (useLearned=1) & kalibrasi Live TP1/TP2/TP3.
 */
final class TripleBottomLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var float[] */
    private const QUICK_TOLERANCES = [2.0, 3.0, 4.0];

    /** @var float[] */
    private const DEEP_TOLERANCES = [1.5, 2.0, 3.0, 4.0, 5.0];

    private TripleBottomBacktestService $backtestService;
    private TripleBottomService $tbService;

    public function __construct(
        ?TripleBottomBacktestService $backtestService = null,
        ?TripleBottomService $tbService = null
    ) {
        $this->tbService = $tbService ?? new TripleBottomService();
        $this->backtestService = $backtestService ?? new TripleBottomBacktestService($this->tbService);
    }

    /**
     * Pastikan tabel Triple Bottom Learning tersedia (auto-provision bila migrasi belum dijalankan).
     */
    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [TbLearningProfile::tableName(), TbBacktestTrial::tableName()],
            '@app/migrations/m261130_113000_create_tb_learning_tables.php',
            'm261130_113000_create_tb_learning_tables'
        );
    }

    /**
     * Rekam satu hasil backtest Triple Bottom ke dalam profil pembelajaran & log trial.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = TbBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?TbLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params       = $backtestResult['params'] ?? [];
        $timeframe    = TripleBottomService::normalizeTimeframe((int) ($params['timeframe'] ?? TripleBottomBacktestService::TIMEFRAME_1D));
        $patternType  = (string) ($params['patternType'] ?? TripleBottomService::PATTERN_ALL);
        $toleranceStr = number_format(round((float) ($params['tolerancePercent'] ?? 3.0), 1), 1, '.', '');
        $entryMode    = (string) ($params['entryMode'] ?? TripleBottomBacktestService::MODE_BREAKOUT);
        $tpModel      = (string) ($params['tpModel'] ?? TripleBottomBacktestService::TP_MODEL_MEASURED);
        $trendFilter  = !empty($params['trendFilter']) ? 1 : 0;
        $volumeFilter = !empty($params['volumeFilter']) ? 1 : 0;
        $trailingSl   = !empty($params['trailingSl']) ? 1 : 0;

        $now = time();
        $profile = TbLearningProfile::findOne([
            'stock_id'      => (int) $stock->id,
            'timeframe'     => $timeframe,
            'pattern_type'  => $patternType,
            'tolerance_pct' => $toleranceStr,
            'entry_mode'    => $entryMode,
            'tp_model'      => $tpModel,
            'trend_filter'  => $trendFilter,
            'volume_filter' => $volumeFilter,
            'trailing_sl'   => $trailingSl,
        ]);

        if ($profile === null) {
            $profile = new TbLearningProfile();
            $profile->stock_id       = (int) $stock->id;
            $profile->symbol         = (string) $stock->symbol;
            $profile->timeframe      = $timeframe;
            $profile->pattern_type   = $patternType;
            $profile->tolerance_pct  = (float) $toleranceStr;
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

        $trial = new TbBacktestTrial();
        $trial->profile_id    = (int) $profile->id;
        $trial->stock_id      = (int) $stock->id;
        $trial->symbol        = (string) $stock->symbol;
        $trial->timeframe     = $timeframe;
        $trial->pattern_type  = $patternType;
        $trial->tolerance_pct = (float) $toleranceStr;
        $trial->entry_mode    = $entryMode;
        $trial->tp_model      = $tpModel;
        $trial->trend_filter  = $trendFilter;
        $trial->volume_filter = $volumeFilter;
        $trial->trailing_sl   = $trailingSl;
        BacktestMetricsHelper::populateTrialFromBacktest($trial, $backtestResult, $source, $now);
        $trial->save(false);

        if ($refreshBest) {
            $this->refreshBestProfile((int) $stock->id, $timeframe, $patternType);
            $profile->refresh();
        }

        return $profile;
    }

    /**
     * Jalankan proses Auto-Learning Triple Bottom untuk menemukan setup & model TP paling optimal.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database Triple Bottom Learning belum tersedia.',
            ];
        }

        $timeframe = TripleBottomService::normalizeTimeframe($timeframe);
        $t0 = microtime(true);
        $mode = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLookback = (int) ($options['lookbackCandles'] ?? 300);
        $patternType = (string) ($options['patternType'] ?? TripleBottomService::PATTERN_ALL);
        if (!array_key_exists($patternType, TripleBottomService::getPatternTypes())) {
            $patternType = TripleBottomService::PATTERN_ALL;
        }
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $minSeparation = (int) ($options['minSeparation'] ?? TripleBottomService::DEFAULT_MIN_SEPARATION);
        $maxSeparation = (int) ($options['maxSeparation'] ?? 45);
        $necklineMinDepth = (float) ($options['necklineMinDepth'] ?? TripleBottomService::NECKLINE_MIN_DEPTH);
        $minRr = (float) ($options['minRr'] ?? 1.20);
        $maxBreakoutZone = (float) ($options['maxBreakoutZone'] ?? 3.0);
        $source = (string) ($options['source'] ?? TbBacktestTrial::SOURCE_LEARNING);

        $tolerances = ($mode === self::MODE_DEEP) ? self::DEEP_TOLERANCES : self::QUICK_TOLERANCES;
        $entryModes = ($mode === self::MODE_DEEP)
            ? [TripleBottomBacktestService::MODE_BREAKOUT, TripleBottomBacktestService::MODE_ALL, TripleBottomBacktestService::MODE_EARLY]
            : [TripleBottomBacktestService::MODE_BREAKOUT, TripleBottomBacktestService::MODE_ALL];
        $tpModels = TripleBottomBacktestService::getTpModelNames();
        $filterCombos = ($mode === self::MODE_DEEP)
            ? [[1, 1], [1, 0], [0, 1], [0, 0]]
            : [[1, 1], [1, 0]];

        // Muat candle sekali saja hingga 500 bar untuk verifikasi multi-horizon
        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLookback, 500) : max($primaryLookback, 400);
        [$allCandles, $approx] = $this->tbService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback);

        if (count($allCandles) < 45) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . TripleBottomService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk learning Triple Bottom (butuh minimal 45 bar).',
            ];
        }

        $primaryCandles = array_slice($allCandles, -$primaryLookback);
        $candidates = [];
        $testedCount = 0;

        // Pre-compute geometri Triple Bottom / IHS sekali per toleransi
        $patternCaches = [];
        foreach ($tolerances as $tol) {
            $patternCaches[(string) $tol] = $this->backtestService->buildPatternCache($primaryCandles, [
                'timeframe'        => $timeframe,
                'tolerancePercent' => $tol,
                'minSeparation'    => $minSeparation,
                'maxSeparation'    => $maxSeparation,
                'necklineMinDepth' => $necklineMinDepth,
                'patternType'      => $patternType,
                'maxBreakoutZone'  => $maxBreakoutZone,
            ]);
        }

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($tolerances as $tol) {
                $precomp = $patternCaches[(string) $tol];
                foreach ($filterCombos as [$trendF, $volF]) {
                    foreach ($entryModes as $entryMode) {
                        foreach ($tpModels as $tpModel) {
                            $bt = $this->backtestService->runStockBacktest($stock, [
                                'timeframe'           => $timeframe,
                                'lookbackCandles'     => $primaryLookback,
                                'patternType'         => $patternType,
                                'tolerancePercent'    => $tol,
                                'minSeparation'       => $minSeparation,
                                'maxSeparation'       => $maxSeparation,
                                'necklineMinDepth'    => $necklineMinDepth,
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
                                'precomputedPatterns' => $precomp,
                            ]);
                            $testedCount++;
                            if (empty($bt['success'])) {
                                continue;
                            }
                            $prof = $this->recordBacktestResult($stock, $bt, $source, false);
                            if ($prof !== null) {
                                $candidates[] = [
                                    'profile'   => $prof,
                                    'tol'       => $tol,
                                    'entryMode' => $entryMode,
                                    'tpModel'   => $tpModel,
                                    'trendF'    => $trendF,
                                    'volF'      => $volF,
                                    'score'     => (float) $prof->composite_score,
                                    'trades'    => (int) $prof->total_trades,
                                ];
                            }
                        }
                    }
                }
            }

            // Multi-Horizon Verification untuk kandidat teratas
            $validCandidates = array_values(array_filter($candidates, fn ($c) => $c['trades'] > 0));
            if (empty($validCandidates)) {
                $validCandidates = $candidates;
            }
            usort($validCandidates, fn ($a, $b) => $b['score'] <=> $a['score']);

            $topVerifyCount = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === TripleBottomBacktestService::TIMEFRAME_1D || count($allCandles) >= 400) ? [150, 500] : [150];
            $horizonPatternCaches = [];

            foreach (array_slice($validCandidates, 0, $topVerifyCount) as $cand) {
                foreach ($extraLookbacks as $lb) {
                    if ($lb === $primaryLookback || count($allCandles) < min($lb, 120)) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -$lb);
                    if (count($subCandles) < 45) {
                        continue;
                    }
                    $hKey = $lb . '_' . $cand['tol'];
                    if (!isset($horizonPatternCaches[$hKey])) {
                        $horizonPatternCaches[$hKey] = $this->backtestService->buildPatternCache($subCandles, [
                            'timeframe'        => $timeframe,
                            'tolerancePercent' => $cand['tol'],
                            'minSeparation'    => $minSeparation,
                            'maxSeparation'    => $maxSeparation,
                            'necklineMinDepth' => $necklineMinDepth,
                            'patternType'      => $patternType,
                            'maxBreakoutZone'  => $maxBreakoutZone,
                        ]);
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'           => $timeframe,
                        'lookbackCandles'     => $lb,
                        'patternType'         => $patternType,
                        'tolerancePercent'    => $cand['tol'],
                        'minSeparation'       => $minSeparation,
                        'maxSeparation'       => $maxSeparation,
                        'necklineMinDepth'    => $necklineMinDepth,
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
                        'precomputedPatterns' => $horizonPatternCaches[$hKey],
                    ]);
                    $testedCount++;
                    if (!empty($btExtra['success'])) {
                        $this->recordBacktestResult($stock, $btExtra, $source, false);
                    }
                }
            }

            $bestProfile = $this->refreshBestProfile((int) $stock->id, $timeframe, $patternType);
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
            'pattern_type' => $patternType,
            'mode'         => $mode,
            'tested_count' => $testedCount,
            'elapsed_ms'   => $elapsedMs,
            'best_profile' => $bestProfile,
            'leaderboard'  => $this->getLeaderboard((int) $stock->id, $timeframe, 15, $patternType),
            'by_tolerance' => $this->getBestByTolerance((int) $stock->id, $timeframe, $patternType),
            'by_tp_model'  => $this->getBestByTpModel((int) $stock->id, $timeframe, $patternType),
        ];
    }

    /**
     * Tandai 1 profil pemenang terbaik (is_best = 1) untuk (stock_id, timeframe, pattern_type).
     */
    public function refreshBestProfile(int $stockId, int $timeframe, string $patternType = TripleBottomService::PATTERN_ALL): ?TbLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        $timeframe = TripleBottomService::normalizeTimeframe($timeframe);
        try {
            $profiles = TbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'pattern_type' => $patternType])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            TbLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe, 'pattern_type' => $patternType]);
            TbLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;

            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe, string $patternType = TripleBottomService::PATTERN_ALL): ?TbLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        $timeframe = TripleBottomService::normalizeTimeframe($timeframe);
        try {
            $best = TbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'pattern_type' => $patternType, 'is_best' => 1])
                ->one();
            if ($best === null && $patternType !== TripleBottomService::PATTERN_ALL) {
                $best = TbLearningProfile::find()
                    ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'pattern_type' => TripleBottomService::PATTERN_ALL, 'is_best' => 1])
                    ->one();
            }
            return $best;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return TbLearningProfile[]
     */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15, string $patternType = TripleBottomService::PATTERN_ALL): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = TripleBottomService::normalizeTimeframe($timeframe);
        try {
            return TbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'pattern_type' => $patternType])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil performa terbaik untuk tiap nilai toleransi Triple Bottom.
     *
     * @return TbLearningProfile[]
     */
    public function getBestByTolerance(int $stockId, int $timeframe, string $patternType = TripleBottomService::PATTERN_ALL): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = TripleBottomService::normalizeTimeframe($timeframe);
        try {
            $all = TbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'pattern_type' => $patternType])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $byTol = [];
        foreach ($all as $p) {
            $k = number_format((float) $p->tolerance_pct, 1, '.', '');
            if (!isset($byTol[$k])) {
                $byTol[$k] = $p;
            }
        }
        uksort($byTol, fn ($a, $b) => ((float) $a) <=> ((float) $b));
        return array_values($byTol);
    }

    /**
     * Ambil performa terbaik untuk tiap model Take Profit (Learning TP Comparison).
     *
     * @return TbLearningProfile[]
     */
    public function getBestByTpModel(int $stockId, int $timeframe, string $patternType = TripleBottomService::PATTERN_ALL): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = TripleBottomService::normalizeTimeframe($timeframe);
        try {
            $all = TbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'pattern_type' => $patternType])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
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
     * @return array<int, TbLearningProfile|null>
     */
    public function getCrossTimeframeSummary(int $stockId, string $patternType = TripleBottomService::PATTERN_ALL): array
    {
        $out = [];
        foreach ([
            TripleBottomService::TIMEFRAME_1H,
            TripleBottomService::TIMEFRAME_2H,
            TripleBottomService::TIMEFRAME_4H,
            TripleBottomService::TIMEFRAME_1D,
        ] as $tf) {
            $out[$tf] = $this->getBestSetup($stockId, $tf, $patternType);
        }
        return $out;
    }

    /**
     * Peta [stock_id => ['tolerance', 'tolerance_pct', 'entry_mode']] untuk scanner useLearned=1.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLearnedConfigMap(int $timeframe, string $patternType = TripleBottomService::PATTERN_ALL): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe, $patternType);
        $map = [];
        foreach ($profiles as $stockId => $r) {
            $tolPct = (float) ($r['tolerance_pct'] ?? 3.0);
            $map[$stockId] = [
                'tolerance'     => $tolPct / 100.0,
                'tolerance_pct' => $tolPct,
                'entry_mode'    => (string) ($r['entry_mode'] ?? 'breakout'),
            ];
        }
        return $map;
    }

    /**
     * Peta [stock_id => ['tp_model', 'tp_meta']] untuk kalibrasi live TP scanner index.
     *
     * @return array<int, array{tp_model: string, tp_meta: array}>
     */
    public function getLearnedTpOverrideMap(int $timeframe, string $patternType = TripleBottomService::PATTERN_ALL): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe, $patternType);
        $map = [];
        foreach ($profiles as $stockId => $p) {
            $rawMeta = !empty($p['tested_meta']) ? json_decode((string) $p['tested_meta'], true) : null;
            $tpMeta = is_array($rawMeta['tp_stats'] ?? null) ? $rawMeta['tp_stats'] : [];
            $tpMeta['certainty_score'] = (float) ($p['certainty_score'] ?? ($tpMeta['certainty_score'] ?? 0.0));
            $map[$stockId] = [
                'tp_model' => (string) ($p['tp_model'] ?? TripleBottomBacktestService::TP_MODEL_MEASURED),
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
    public function getLearnedProfileMap(int $timeframe, string $patternType = TripleBottomService::PATTERN_ALL): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = TripleBottomService::normalizeTimeframe($timeframe);
        try {
            $rows = TbLearningProfile::find()
                ->where(['timeframe' => $timeframe, 'is_best' => 1, 'pattern_type' => $patternType])
                ->asArray()
                ->all();
            if (empty($rows) && $patternType !== TripleBottomService::PATTERN_ALL) {
                $rows = TbLearningProfile::find()
                    ->where(['timeframe' => $timeframe, 'is_best' => 1, 'pattern_type' => TripleBottomService::PATTERN_ALL])
                    ->asArray()
                    ->all();
            }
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
