<?php

declare(strict_types=1);

namespace app\services;

use app\models\DbBacktestTrial;
use app\models\DbLearningProfile;
use app\models\Stock;
use Yii;

/**
 * DoubleBottomLearningService
 *
 * Mesin pembelajaran adaptif & memori historis untuk strategi Double Bottom per saham & timeframe:
 * - Menguji kombinasi Toleransi B1-B2 (%), Entry Mode (Breakout A+, Early B2, Semua), TP Model (Measured W,
 *   Tight, Balanced, ATR-Smart, Adaptive, Standard), serta Filter Guard (Trend Guard & Volume Guard).
 * - Memakai precomputed pattern cache agar evaluasi puluhan setup selesai cepat (< 2 detik).
 * - Memvalidasi kandidat teratas pada multi-horizon (150 / 300 / 500 bar) untuk kepastian OOS.
 * - Menyediakan peta override optimal untuk Scanner Index (useLearned=1) dan kalibrasi TP1/TP2/TP3 live.
 */
final class DoubleBottomLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var float[] */
    private const QUICK_TOLERANCES = [2.0, 2.5, 3.5];

    /** @var float[] */
    private const DEEP_TOLERANCES = [1.5, 2.0, 2.5, 3.5, 5.0];

    private DoubleBottomBacktestService $backtestService;
    private DoubleBottomService $dbService;

    public function __construct(
        ?DoubleBottomBacktestService $backtestService = null,
        ?DoubleBottomService $dbService = null
    ) {
        $this->dbService = $dbService ?? new DoubleBottomService();
        $this->backtestService = $backtestService ?? new DoubleBottomBacktestService($this->dbService);
    }

    /**
     * Pastikan tabel Double Bottom Learning tersedia (auto-provision bila migrasi belum dijalankan).
     */
    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [DbLearningProfile::tableName(), DbBacktestTrial::tableName()],
            '@app/migrations/m261130_103000_create_db_learning_tables.php',
            'm261130_103000_create_db_learning_tables'
        );
    }

    /**
     * Rekam satu hasil backtest Double Bottom ke dalam profil pembelajaran & log trial.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = DbBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?DbLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params       = $backtestResult['params'] ?? [];
        $timeframe    = (int) ($params['timeframe'] ?? DoubleBottomBacktestService::TIMEFRAME_1D);
        $toleranceStr = number_format(round((float) ($params['tolerancePercent'] ?? 2.5), 1), 1, '.', '');
        $entryMode    = (string) ($params['entryMode'] ?? DoubleBottomBacktestService::MODE_BREAKOUT);
        $tpModel      = (string) ($params['tpModel'] ?? DoubleBottomBacktestService::TP_MODEL_MEASURED);
        $trendFilter  = !empty($params['trendFilter']) ? 1 : 0;
        $volumeFilter = !empty($params['volumeFilter']) ? 1 : 0;
        $trailingSl   = !empty($params['trailingSl']) ? 1 : 0;

        $now = time();
        $profile = DbLearningProfile::findOne([
            'stock_id'      => (int) $stock->id,
            'timeframe'     => $timeframe,
            'tolerance_pct' => $toleranceStr,
            'entry_mode'    => $entryMode,
            'tp_model'      => $tpModel,
            'trend_filter'  => $trendFilter,
            'volume_filter' => $volumeFilter,
            'trailing_sl'   => $trailingSl,
        ]);

        if ($profile === null) {
            $profile = new DbLearningProfile();
            $profile->stock_id       = (int) $stock->id;
            $profile->symbol         = (string) $stock->symbol;
            $profile->timeframe      = $timeframe;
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

        $trial = new DbBacktestTrial();
        $trial->profile_id    = (int) $profile->id;
        $trial->stock_id      = (int) $stock->id;
        $trial->symbol        = (string) $stock->symbol;
        $trial->timeframe     = $timeframe;
        $trial->tolerance_pct = (float) $toleranceStr;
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
     * Jalankan proses Auto-Learning Double Bottom untuk menemukan kombinasi Toleransi, Entry Mode,
     * Target Profit Model, dan Filter Guard terbaik untuk 1 saham & 1 timeframe.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database Double Bottom Learning belum tersedia.',
            ];
        }

        $t0 = microtime(true);
        $mode = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLookback = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $minSeparation = (int) ($options['minSeparation'] ?? DoubleBottomService::DEFAULT_MIN_SEPARATION);
        $maxSeparation = (int) ($options['maxSeparation'] ?? 35);
        $necklineMinDepth = (float) ($options['necklineMinDepth'] ?? DoubleBottomService::NECKLINE_MIN_DEPTH);
        $minRr = (float) ($options['minRr'] ?? 1.20);
        $maxBreakoutZone = (float) ($options['maxBreakoutZone'] ?? 3.5);
        $source = (string) ($options['source'] ?? DbBacktestTrial::SOURCE_LEARNING);

        $tolerances = ($mode === self::MODE_DEEP) ? self::DEEP_TOLERANCES : self::QUICK_TOLERANCES;
        $entryModes = ($mode === self::MODE_DEEP)
            ? [DoubleBottomBacktestService::MODE_BREAKOUT, DoubleBottomBacktestService::MODE_ALL, DoubleBottomBacktestService::MODE_EARLY]
            : [DoubleBottomBacktestService::MODE_BREAKOUT, DoubleBottomBacktestService::MODE_ALL];
        $tpModels = DoubleBottomBacktestService::getTpModelNames();
        $filterCombos = ($mode === self::MODE_DEEP)
            ? [[1, 1], [1, 0], [0, 1], [0, 0]]
            : [[1, 1], [1, 0]];
        $trendValues = [1, 0];

        // Muat candle sekali saja (hingga 500 bar untuk verifikasi multi-horizon)
        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLookback, 500) : max($primaryLookback, 400);
        [$allCandles, $approx] = $this->dbService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback);

        if (count($allCandles) < 40) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . DoubleBottomService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk learning Double Bottom (butuh minimal 40 bar).',
            ];
        }

        $dailyCandlesAll = ($timeframe !== DoubleBottomBacktestService::TIMEFRAME_1D)
            ? $this->dbService->getAnalysisCandles((int) $stock->id, DoubleBottomBacktestService::TIMEFRAME_1D, max(200, (int) ceil(count($allCandles) / 2) + 60))[0]
            : [];

        $primaryCandles = array_slice($allCandles, -$primaryLookback);
        $candidates = [];
        $testedCount = 0;

        // Pre-compute raw Double Bottom geometry sekali per (tolerance × trendFilter)
        $patternCaches = [];
        foreach ($tolerances as $tol) {
            foreach ($trendValues as $tfVal) {
                $cKey = $tol . '_' . $tfVal;
                $patternCaches[$cKey] = $this->backtestService->buildPatternCache($primaryCandles, $dailyCandlesAll, [
                    'timeframe'        => $timeframe,
                    'tolerancePercent' => $tol,
                    'minSeparation'    => $minSeparation,
                    'maxSeparation'    => $maxSeparation,
                    'necklineMinDepth' => $necklineMinDepth,
                    'trendFilter'      => (bool) $tfVal,
                    'maxBreakoutZone'  => $maxBreakoutZone,
                ]);
            }
        }

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($tolerances as $tol) {
                foreach ($filterCombos as [$trendF, $volF]) {
                    $cKey = $tol . '_' . $trendF;
                    $precomp = $patternCaches[$cKey];
                    foreach ($entryModes as $entryMode) {
                        foreach ($tpModels as $tpModel) {
                            $bt = $this->backtestService->runStockBacktest($stock, [
                                'timeframe'           => $timeframe,
                                'lookbackCandles'     => $primaryLookback,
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
                                'dailyCandles'        => $dailyCandlesAll,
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

            // Multi-Horizon Verification untuk kandidat teratas yang memiliki trade tuntas
            $validCandidates = array_values(array_filter($candidates, fn ($c) => $c['trades'] > 0));
            if (empty($validCandidates)) {
                $validCandidates = $candidates;
            }
            usort($validCandidates, fn ($a, $b) => $b['score'] <=> $a['score']);

            $topVerifyCount = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === DoubleBottomBacktestService::TIMEFRAME_1D || count($allCandles) >= 400) ? [150, 500] : [150];
            $horizonPatternCaches = [];

            foreach (array_slice($validCandidates, 0, $topVerifyCount) as $cand) {
                foreach ($extraLookbacks as $lb) {
                    if ($lb === $primaryLookback || count($allCandles) < min($lb, 120)) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -$lb);
                    if (count($subCandles) < 40) {
                        continue;
                    }
                    $hKey = $lb . '_' . $cand['tol'] . '_' . $cand['trendF'];
                    if (!isset($horizonPatternCaches[$hKey])) {
                        $horizonPatternCaches[$hKey] = $this->backtestService->buildPatternCache($subCandles, $dailyCandlesAll, [
                            'timeframe'        => $timeframe,
                            'tolerancePercent' => $cand['tol'],
                            'minSeparation'    => $minSeparation,
                            'maxSeparation'    => $maxSeparation,
                            'necklineMinDepth' => $necklineMinDepth,
                            'trendFilter'      => (bool) $cand['trendF'],
                            'maxBreakoutZone'  => $maxBreakoutZone,
                        ]);
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'           => $timeframe,
                        'lookbackCandles'     => $lb,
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
                        'dailyCandles'        => $dailyCandlesAll,
                        'precomputedPatterns' => $horizonPatternCaches[$hKey],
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
            'by_tolerance' => $this->getBestByTolerance((int) $stock->id, $timeframe),
            'by_tp_model'  => $this->getBestByTpModel((int) $stock->id, $timeframe),
        ];
    }

    /**
     * Tandai 1 profil pemenang terbaik (is_best = 1) untuk pasangan (stock_id, timeframe).
     */
    public function refreshBestProfile(int $stockId, int $timeframe): ?DbLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            $profiles = DbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            DbLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            DbLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;

            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?DbLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            return DbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return DbLearningProfile[]
     */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            return DbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil performa terbaik untuk tiap nilai toleransi Double Bottom (1.5% .. 5.0%).
     *
     * @return DbLearningProfile[]
     */
    public function getBestByTolerance(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = DbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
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
     * @return DbLearningProfile[]
     */
    public function getBestByTpModel(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = DbLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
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
     * Ringkasan setup terbaik di seluruh timeframe (1H, 2H, 4H, 1D) untuk 1 saham.
     *
     * @return array<int, DbLearningProfile|null>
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
     * Peta [stock_id => ['tolerance' => float, 'tolerance_pct' => float, 'entry_mode' => string]]
     * untuk override scanner index saat useLearned=1.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLearnedConfigMap(int $timeframe): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe);
        $map = [];
        foreach ($profiles as $stockId => $r) {
            $tolPct = (float) ($r['tolerance_pct'] ?? 2.5);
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
    public function getLearnedTpOverrideMap(int $timeframe): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe);
        $map = [];
        foreach ($profiles as $stockId => $p) {
            $rawMeta = !empty($p['tested_meta']) ? json_decode((string) $p['tested_meta'], true) : null;
            $tpMeta = is_array($rawMeta['tp_stats'] ?? null) ? $rawMeta['tp_stats'] : [];
            $tpMeta['certainty_score'] = (float) ($p['certainty_score'] ?? ($tpMeta['certainty_score'] ?? 0.0));
            $map[$stockId] = [
                'tp_model' => (string) ($p['tp_model'] ?? DoubleBottomBacktestService::TP_MODEL_MEASURED),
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
        try {
            $rows = DbLearningProfile::find()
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
