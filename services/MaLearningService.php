<?php

declare(strict_types=1);

namespace app\services;

use app\models\MaBacktestTrial;
use app\models\MaLearningProfile;
use app\models\Stock;
use Yii;

/**
 * MaLearningService
 *
 * Mesin pembelajaran adaptif & memori historis untuk strategi Moving Average
 * per kode saham dan timeframe:
 * - Membandingkan SMA vs EMA dan berbagai pasangan Fast/Slow Period (5/20, 8/21, 10/30, 12/26, 20/50, 50/200, dst.)
 * - Mengakumulasi riwayat backtest lintas snapshot tanggal & multi-horizon (150/300/500 bar)
 * - Menghitung Tingkat Kepastian Setup (Certainty Score 0-100%) dan Composite Score
 * - Menyediakan setup MA terbaik untuk setiap (stock_id, timeframe) pada halaman Detail & Scanner Index.
 */
final class MaLearningService
{
    public const MODE_QUICK = 'quick';
    public const MODE_DEEP  = 'deep';

    private const QUICK_PAIRS = [
        [5, 20],
        [8, 21],
        [10, 30],
        [12, 26],
        [20, 50],
        [50, 200],
    ];

    private const DEEP_PAIRS = [
        [5, 13],
        [5, 20],
        [8, 21],
        [9, 21],
        [10, 20],
        [10, 30],
        [12, 26],
        [13, 34],
        [15, 50],
        [20, 50],
        [20, 100],
        [50, 200],
    ];

    private MaBacktestService $backtestService;
    private MovingAverageService $maService;

    public function __construct(
        ?MaBacktestService $backtestService = null,
        ?MovingAverageService $maService = null
    ) {
        $this->backtestService = $backtestService ?? new MaBacktestService();
        $this->maService = $maService ?? new MovingAverageService();
    }

    public function ensureTablesReady(): bool
    {
        return BacktestMetricsHelper::ensureTablesReady(
            [MaLearningProfile::tableName(), MaBacktestTrial::tableName()],
            '@app/migrations/m261129_081500_create_ma_learning_tables.php',
            'm261129_081500_create_ma_learning_tables'
        );
    }

    /**
     * Rekam satu hasil backtest Moving Average ke dalam profil pembelajaran & log trial.
     */
    public function recordBacktestResult(
        Stock $stock,
        array $backtestResult,
        string $source = MaBacktestTrial::SOURCE_MANUAL,
        bool $refreshBest = true
    ): ?MaLearningProfile {
        if (empty($backtestResult['success']) || !$this->ensureTablesReady()) {
            return null;
        }

        $params        = $backtestResult['params'] ?? [];
        $timeframe     = (int) ($params['timeframe'] ?? MaBacktestService::TIMEFRAME_1D);
        $maType        = strtolower((string) ($params['maType'] ?? 'sma'));
        $fastPeriod    = (int) ($params['fastPeriod'] ?? 20);
        $slowPeriod    = (int) ($params['slowPeriod'] ?? 50);
        $tpModel       = (string) ($params['tpModel'] ?? 'standard');
        $trendFilter   = !empty($params['trendFilter']) ? 1 : 0;
        $confirmFilter = !empty($params['confirmFilter']) ? 1 : 0;

        $now = time();
        $profile = MaLearningProfile::findOne([
            'stock_id'       => (int) $stock->id,
            'timeframe'      => $timeframe,
            'ma_type'        => $maType,
            'fast_period'    => $fastPeriod,
            'slow_period'    => $slowPeriod,
            'tp_model'       => $tpModel,
            'trend_filter'   => $trendFilter,
            'confirm_filter' => $confirmFilter,
        ]);

        if ($profile === null) {
            $profile = new MaLearningProfile();
            $profile->stock_id       = (int) $stock->id;
            $profile->symbol         = (string) $stock->symbol;
            $profile->timeframe      = $timeframe;
            $profile->ma_type        = $maType;
            $profile->fast_period    = $fastPeriod;
            $profile->slow_period    = $slowPeriod;
            $profile->tp_model       = $tpModel;
            $profile->trend_filter   = $trendFilter;
            $profile->confirm_filter = $confirmFilter;
            $profile->backtest_count = 0;
            $profile->is_best        = 0;
        }

        BacktestMetricsHelper::applyBacktestToProfile($profile, $backtestResult, $source, $now);
        $profile->save(false);

        $trial = new MaBacktestTrial();
        $trial->profile_id     = (int) $profile->id;
        $trial->stock_id       = (int) $stock->id;
        $trial->symbol         = (string) $stock->symbol;
        $trial->timeframe      = $timeframe;
        $trial->ma_type        = $maType;
        $trial->fast_period    = $fastPeriod;
        $trial->slow_period    = $slowPeriod;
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
     * Jalankan proses Auto-Learning Moving Average untuk 1 saham pada 1 timeframe.
     *
     * @return array<string, mixed>
     */
    public function optimizeForStock(Stock $stock, int $timeframe, array $options = []): array
    {
        if (!$this->ensureTablesReady()) {
            return [
                'success' => false,
                'message' => 'Tabel database MA Learning belum tersedia.',
            ];
        }

        $t0 = microtime(true);
        $mode = ($options['mode'] ?? self::MODE_QUICK) === self::MODE_DEEP ? self::MODE_DEEP : self::MODE_QUICK;
        $primaryLookback = (int) ($options['lookbackCandles'] ?? 300);
        $feePct = (float) ($options['feePct'] ?? 0.30);
        $slippagePct = (float) ($options['slippagePct'] ?? 0.10);
        $source = (string) ($options['source'] ?? MaBacktestTrial::SOURCE_LEARNING);

        $pairs = ($mode === self::MODE_DEEP) ? self::DEEP_PAIRS : self::QUICK_PAIRS;
        $maTypes = ['sma', 'ema'];
        $tpModels = BacktestMetricsHelper::getTpModelNames();
        $filterCombos = ($mode === self::MODE_DEEP)
            ? [[1, 1], [1, 0], [0, 1], [0, 0]]
            : [[1, 1]];

        // Muat candle 1 kali dengan ruang warm-up cukup untuk MA200 + horizon 500 bar
        $maxFetchLookback = ($mode === self::MODE_DEEP) ? max($primaryLookback + 220, 720) : max($primaryLookback + 220, 520);
        [$allCandles, $approx] = $this->maService->getCandles((int) $stock->id, $timeframe, $maxFetchLookback, 35);

        if (count($allCandles) < 40) {
            return [
                'success' => false,
                'message' => "Data historis {$stock->symbol} pada timeframe " . MovingAverageService::getTimeframeLabel($timeframe) . ' belum mencukupi untuk learning MA.',
            ];
        }

        $primarySlice = array_slice($allCandles, -($primaryLookback + 220));
        $candidates = [];
        $testedCount = 0;

        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach ($pairs as [$fast, $slow]) {
                if (count($primarySlice) < $slow + 25) {
                    continue;
                }
                foreach ($maTypes as $maType) {
                    foreach ($tpModels as $tpModel) {
                        foreach ($filterCombos as [$trendF, $confirmF]) {
                            $bt = $this->backtestService->runStockBacktest($stock, [
                                'timeframe'       => $timeframe,
                                'maType'          => $maType,
                                'fastPeriod'      => $fast,
                                'slowPeriod'      => $slow,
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
                                    'maType'   => $maType,
                                    'fast'     => $fast,
                                    'slow'     => $slow,
                                    'tpModel'  => $tpModel,
                                    'trendF'   => $trendF,
                                    'confirmF' => $confirmF,
                                    'score'    => (float) $prof->composite_score,
                                ];
                            }
                        }
                    }
                }
            }

            // Multi-Horizon Verification untuk kandidat terbaik di 150 & 500 bar
            usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $topVerifyCount = ($mode === self::MODE_DEEP) ? 8 : 5;
            $extraLookbacks = ($timeframe === MaBacktestService::TIMEFRAME_1D || count($allCandles) >= 450) ? [150, 500] : [150];

            foreach (array_slice($candidates, 0, $topVerifyCount) as $cand) {
                foreach ($extraLookbacks as $lb) {
                    if ($lb === $primaryLookback) {
                        continue;
                    }
                    $subCandles = array_slice($allCandles, -($lb + $cand['slow'] + 25));
                    if (count($subCandles) < $cand['slow'] + 25) {
                        continue;
                    }
                    $btExtra = $this->backtestService->runStockBacktest($stock, [
                        'timeframe'       => $timeframe,
                        'maType'          => $cand['maType'],
                        'fastPeriod'      => $cand['fast'],
                        'slowPeriod'      => $cand['slow'],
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
            'by_setup'     => $this->getBestBySetupPair((int) $stock->id, $timeframe),
        ];
    }

    public function refreshBestProfile(int $stockId, int $timeframe): ?MaLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }

        try {
            $profiles = MaLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC, 'certainty_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->all();

            if (empty($profiles)) {
                return null;
            }

            $winner = $profiles[0];
            MaLearningProfile::updateAll(['is_best' => 0], ['stock_id' => $stockId, 'timeframe' => $timeframe]);
            MaLearningProfile::updateAll(['is_best' => 1], ['id' => (int) $winner->id]);
            $winner->is_best = 1;

            return $winner;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getBestSetup(int $stockId, int $timeframe): ?MaLearningProfile
    {
        if (!$this->ensureTablesReady()) {
            return null;
        }
        try {
            return MaLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe, 'is_best' => 1])
                ->one();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** @return MaLearningProfile[] */
    public function getLeaderboard(int $stockId, int $timeframe, int $limit = 15): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            return MaLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['is_best' => SORT_DESC, 'composite_score' => SORT_DESC, 'combined_net_return' => SORT_DESC])
                ->limit($limit)
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Ambil performa terbaik untuk tiap pasangan (ma_type + fast/slow) pada 1 saham & timeframe.
     *
     * @return MaLearningProfile[]
     */
    public function getBestBySetupPair(int $stockId, int $timeframe): array
    {
        if (!$this->ensureTablesReady()) {
            return [];
        }
        try {
            $all = MaLearningProfile::find()
                ->where(['stock_id' => $stockId, 'timeframe' => $timeframe])
                ->orderBy(['composite_score' => SORT_DESC])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }

        $grouped = [];
        foreach ($all as $p) {
            $key = $p->ma_type . '_' . $p->fast_period . '_' . $p->slow_period;
            if (!isset($grouped[$key])) {
                $grouped[$key] = $p;
            }
        }
        return array_slice(array_values($grouped), 0, 12);
    }

    /**
     * Ringkasan setup terbaik di seluruh timeframe (1H, 2H, 4H, 1D).
     *
     * @return array<int, MaLearningProfile|null>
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
     * Peta [stock_id => ['ma_type', 'fast_period', 'slow_period', 'tp_model', 'tp_meta']] untuk scanAll() useLearned.
     *
     * @return array<int, array{ma_type: string, fast_period: int, slow_period: int, tp_model: string, tp_meta: array}>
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
                'ma_type'     => (string) $p['ma_type'],
                'fast_period' => (int) $p['fast_period'],
                'slow_period' => (int) $p['slow_period'],
                'tp_model'    => (string) ($p['tp_model'] ?? 'standard'),
                'tp_meta'     => $tpMeta,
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
            $rows = MaLearningProfile::find()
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
