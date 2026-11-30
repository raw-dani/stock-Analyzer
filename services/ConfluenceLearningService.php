<?php

declare(strict_types=1);

namespace app\services;

use app\models\ScBacktestTrial;
use app\models\ScLearningProfile;
use app\models\Stock;
use Yii;

/**
 * ConfluenceLearningService
 *
 * Mesin pembelajaran adaptif & memori historis untuk Strategy Confluence:
 * - Menguji kombinasi Min Confluence Score, Entry Mode (Strong Buy / All Buy / A+),
 *   Model Target TP (6 model), dan Filter Guard (Higher TF Trend & Volume Confirmation).
 * - Menggunakan 1 kali precomputed signal cache agar evaluasi puluhan setup sangat cepat.
 * - Verifikasi multi-horizon (150 / 300 / 500 bar) untuk kepastian statistik Out-of-Sample.
 * - Menyediakan override Scanner Index (useLearned=1) dan kalibrasi Live TP1/TP2/TP3.
 */
final class ConfluenceLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    /** @var int[] */
    private const QUICK_MIN_SCORES = [55, 65, 75];

    /** @var int[] */
    private const DEEP_MIN_SCORES = [50, 55, 65, 75, 80];

    private ConfluenceBacktestService $backtestService;
    private MultiIndicatorStrategyService $strategyService;

    public function __construct(
        ?ConfluenceBacktestService $backtestService = null,
        ?MultiIndicatorStrategyService $strategyService = null
    ) {
        $this->strategyService = $strategyService ?? new MultiIndicatorStrategyService();
        $this->backtestService = $backtestService ?? new ConfluenceBacktestService($this->strategyService);
    }

    /**
     * Pastikan tabel Strategy Confluence Learning tersedia (auto-provision bila migrasi belum dijalankan).
     */
    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [ScLearningProfile::tableName(), ScBacktestTrial::tableName()],
            '@app/migrations/m261130_163000_create_sc_learning_tables.php',
            'm261130_163000_create_sc_learning_tables'
        );
    }

    /**
     * Rekam satu hasil backtest Strategy Confluence ke dalam profil pembelajaran & log trial.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = ScBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?ScLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params       = $backtestResult['params'] ?? [];
        $timeframe    = MultiIndicatorStrategyService::normalizeTimeframe((int) ($params['timeframe'] ?? ConfluenceBacktestService::TIMEFRAME_1D));
        $minScore     = (int) ($params['minScore'] ?? 60);
        $entryMode    = (string) ($params['entryMode'] ?? ConfluenceBacktestService::MODE_STRONG_BUY);
        $tpModel      = (string) ($params['tpModel'] ?? ConfluenceBacktestService::TP_MODEL_MEASURED);
        $trendFilter  = !empty($params['trendFilter']) ? 1 : 0;
        $volumeFilter = !empty($params['volumeFilter']) ? 1 : 0;
        $trailingSl   = !empty($params['trailingSl']) ? 1 : 0;

        $now = time();
        $profile = ScLearningProfile::findOne([
            'stock_id'      => (int) $stock->id,
            'timeframe'     => $timeframe,
            'min_score'     => $minScore,
            'entry_mode'    => $entryMode,
            'tp_model'      => $tpModel,
            'trend_filter'  => $trendFilter,
            'volume_filter' => $volumeFilter,
            'trailing_sl'   => $trailingSl,
        ]);

        if ($profile === null) {
            $profile = new ScLearningProfile();
            $profile->stock_id       = (int) $stock->id;
            $profile->symbol         = (string) $stock->symbol;
            $profile->timeframe      = $timeframe;
            $profile->min_score      = $minScore;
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

        $trial = new ScBacktestTrial();
        $trial->profile_id    = (int) $profile->id;
        $trial->stock_id      = (int) $stock->id;
        $trial->symbol        = (string) $stock->symbol;
        $trial->timeframe     = $timeframe;
        $trial->min_score     = $minScore;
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
     * Jalankan proses Auto-Learning Strategy Confluence untuk menemukan kombinasi
     * Min Score, Entry Mode, TP Model, dan Filter Guard paling menguntungkan.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database Strategy Confluence Learning belum tersedia.',
            ];
        }

        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe($timeframe);
        $t0 = microtime(true);
        $mode = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLookback = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $minRr = (float) ($options['minRr'] ?? 1.20);
        $source = (string) ($options['source'] ?? ScBacktestTrial::SOURCE_LEARNING);

        $minScores = ($mode === self::MODE_DEEP) ? self::DEEP_MIN_SCORES : self::QUICK_MIN_SCORES;
        $entryModes = ($mode === self::MODE_DEEP)
            ? [ConfluenceBacktestService::MODE_STRONG_BUY, ConfluenceBacktestService::MODE_ALL_BUY, ConfluenceBacktestService::MODE_A_PLUS]
            : [ConfluenceBacktestService::MODE_STRONG_BUY, ConfluenceBacktestService::MODE_ALL_BUY];
        $tpModels = ConfluenceBacktestService::getTpModelNames();
        $filterCombos = ($mode === self::MODE_DEEP)
            ? [[1, 1], [1, 0], [0, 1], [0, 0]]
            : [[1, 1], [1, 0]];

        // Muat candle sekali hingga 500 bar untuk verifikasi multi-horizon
        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLookback, 500) : max($primaryLookback, 400);
        $allCandles = $this->strategyService->getAnalysisCandles((int) $stock->id, $timeframe, $maxFetchLookback);
        $dailyCandles = $this->strategyService->getAnalysisCandles((int) $stock->id, ConfluenceBacktestService::TIMEFRAME_1D, max($maxFetchLookback, 500));

        if (count($allCandles) < 55) {
            return [
                'success' => false,
                'message' => "Data {$stock->symbol} pada timeframe ini belum mencukupi untuk learning Confluence (" . count($allCandles) . ' bar).',
            ];
        }

        $primaryCandles = count($allCandles) > $primaryLookback ? array_slice($allCandles, -$primaryLookback) : $allCandles;
        $primaryCache = $this->backtestService->buildSignalCache($stock, $primaryCandles, $dailyCandles, ['timeframe' => $timeframe]);

        $testedCount = 0;
        $candidates = [];

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($minScores as $ms) {
                foreach ($entryModes as $entryMode) {
                    foreach ($tpModels as $tpModel) {
                        foreach ($filterCombos as [$trendF, $volF]) {
                            $bt = $this->backtestService->runStockBacktest($stock, [
                                'timeframe'          => $timeframe,
                                'lookbackCandles'    => $primaryLookback,
                                'minScore'           => $ms,
                                'feePct'             => $feePct,
                                'slippagePct'        => $slippagePct,
                                'entryMode'          => $entryMode,
                                'tpModel'            => $tpModel,
                                'trendFilter'        => (bool) $trendF,
                                'volumeFilter'       => (bool) $volF,
                                'trailingSl'         => true,
                                'minRr'              => $minRr,
                                'candles'            => $primaryCandles,
                                'dailyCandles'       => $dailyCandles,
                                'precomputedSignals' => $primaryCache,
                            ]);
                            $testedCount++;
                            if (empty($bt['success'])) {
                                continue;
                            }
                            $prof = $this->recordBacktestResult($stock, $bt, $source, false);
                            if ($prof !== null) {
                                $candidates[] = [
                                    'profile'   => $prof,
                                    'minScore'  => $ms,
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

            // Verifikasi Multi-Horizon (150 & 500 bar) untuk kandidat teratas
            $validCandidates = array_values(array_filter($candidates, fn($c) => $c['trades'] > 0));
            if (empty($validCandidates)) {
                $validCandidates = $candidates;
            }
            usort($validCandidates, fn($a, $b) => $b['score'] <=> $a['score']);

            $topVerifyCount = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === ConfluenceBacktestService::TIMEFRAME_1D || count($allCandles) >= 400) ? [150, 500] : [150];
            $horizonCaches = [];

            foreach (array_slice($validCandidates, 0, $topVerifyCount) as $cand) {
                foreach ($extraLookbacks as $lb) {
                    if ($lb === $primaryLookback || count($allCandles) < min($lb, 120)) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -$lb);
                    if (count($subCandles) < 55) {
                        continue;
                    }
                    if (!isset($horizonCaches[$lb])) {
                        $horizonCaches[$lb] = $this->backtestService->buildSignalCache($stock, $subCandles, $dailyCandles, ['timeframe' => $timeframe]);
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'          => $timeframe,
                        'lookbackCandles'    => $lb,
                        'minScore'           => $cand['minScore'],
                        'feePct'             => $feePct,
                        'slippagePct'        => $slippagePct,
                        'entryMode'          => $cand['entryMode'],
                        'tpModel'            => $cand['tpModel'],
                        'trendFilter'        => (bool) $cand['trendF'],
                        'volumeFilter'       => (bool) $cand['volF'],
                        'trailingSl'         => true,
                        'minRr'              => $minRr,
                        'candles'            => $subCandles,
                        'dailyCandles'       => $dailyCandles,
                        'precomputedSignals' => $horizonCaches[$lb],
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
            'by_score'     => $this->getBestByScore((int) $stock->id, $timeframe),
            'by_tp_model'  => $this->getBestByTpModel((int) $stock->id, $timeframe),
        ];
    }

    /**
     * Tandai 1 profil pemenang terbaik (is_best = 1) untuk pasangan (stock_id, timeframe).
     */
    public function refreshBestProfile(int $stockId, int $timeframe): ?ScLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe($timeframe);
        try {
            $profiles = ScLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            ScLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            ScLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;

            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?ScLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe($timeframe);
        try {
            return ScLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @return ScLearningProfile[]
     */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe($timeframe);
        try {
            return ScLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Performa terbaik per tingkat Min Score.
     *
     * @return ScLearningProfile[]
     */
    public function getBestByScore(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe($timeframe);
        try {
            $all = ScLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $byScore = [];
        foreach ($all as $p) {
            $k = (int) $p->min_score;
            if (!isset($byScore[$k])) {
                $byScore[$k] = $p;
            }
        }
        ksort($byScore);
        return array_values($byScore);
    }

    /**
     * Ambil performa terbaik untuk tiap model Take Profit (Learning TP Comparison).
     *
     * @return ScLearningProfile[]
     */
    public function getBestByTpModel(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe($timeframe);
        try {
            $all = ScLearningProfile::find()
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
     * Ringkasan setup terbaik di seluruh timeframe (1H, 2H, 4H, 1D=24) untuk 1 saham.
     *
     * @return array<int, ScLearningProfile|null>
     */
    public function getCrossTimeframeSummary(int $stockId): array
    {
        $out = [];
        foreach ([
            MultiIndicatorStrategyService::TIMEFRAME_1H,
            MultiIndicatorStrategyService::TIMEFRAME_2H,
            MultiIndicatorStrategyService::TIMEFRAME_4H,
            MultiIndicatorStrategyService::TIMEFRAME_1D,
        ] as $tf) {
            $out[$tf] = $this->getBestSetup($stockId, $tf);
        }
        return $out;
    }

    /**
     * Peta [stock_id => ['min_score', 'entry_mode', 'trend_filter', 'volume_filter', 'trailing_sl']] untuk scanner useLearned=1.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLearnedConfigMap(int $timeframe): array
    {
        $profiles = $this->getLearnedProfileMap($timeframe);
        $map = [];
        foreach ($profiles as $stockId => $r) {
            $map[$stockId] = [
                'min_score'     => (int) ($r['min_score'] ?? 60),
                'entry_mode'    => (string) ($r['entry_mode'] ?? ConfluenceBacktestService::MODE_STRONG_BUY),
                'trend_filter'  => !empty($r['trend_filter']) ? 1 : 0,
                'volume_filter' => !empty($r['volume_filter']) ? 1 : 0,
                'trailing_sl'   => !empty($r['trailing_sl']) ? 1 : 0,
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
                'tp_model' => (string) ($p['tp_model'] ?? ConfluenceBacktestService::TP_MODEL_MEASURED),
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
        $timeframe = MultiIndicatorStrategyService::normalizeTimeframe($timeframe);
        try {
            $rows = ScLearningProfile::find()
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
