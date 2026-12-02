<?php

declare(strict_types=1);

namespace app\services;

use app\models\CryptoPrice;
use app\models\Stock;
use app\services\crypto\CryptoBullishPatternService;
use app\services\crypto\CryptoConfluenceService;
use Yii;

/**
 * Rolling Cache Pre-Warming Service untuk seluruh strategi scanner.
 *
 * Menjalankan scan berat di background/CLI secara bergiliran (1 strategi x 1 timeframe per tick)
 * dan menulis ke FileCache dengan cache key + struktur payload yang identik dengan web controller,
 * sehingga halaman web selalu Cache HIT dan terhindar dari timeout.
 */
final class ScannerWarmupService
{
    public const STRATEGY_RSI             = 'rsi';
    public const STRATEGY_BOLLINGER       = 'bollinger';
    public const STRATEGY_STOCHASTIC      = 'stochastic';
    public const STRATEGY_FIBONACCI       = 'fibonacci';
    public const STRATEGY_CANDLESTICK     = 'candlestick';
    public const STRATEGY_MOVING_AVERAGE  = 'moving_average';
    public const STRATEGY_DOUBLE_BOTTOM   = 'double_bottom';
    public const STRATEGY_TRIPLE_BOTTOM   = 'triple_bottom';
    public const STRATEGY_BULLISH_PATTERN = 'bullish_pattern';
    public const STRATEGY_CONFLUENCE      = 'confluence';
    public const STRATEGY_SELL_SIGNALS    = 'sell_signals';
    public const STRATEGY_CRYPTO_CONFLUENCE = 'crypto_confluence';
    public const STRATEGY_CRYPTO_PATTERNS   = 'crypto_patterns';

    private const STOCK_TIMEFRAMES = [24, 4, 2, 1];
    private const CRYPTO_TIMEFRAMES = [
        CryptoPrice::TIMEFRAME_1H,
        CryptoPrice::TIMEFRAME_4H,
        CryptoPrice::TIMEFRAME_1D,
    ];

    private string $stateFile;
    private string $lockFile;

    public function __construct(?string $stateFile = null, ?string $lockFile = null)
    {
        $runtime = Yii::getAlias('@runtime');
        $this->stateFile = $stateFile ?? ($runtime . DIRECTORY_SEPARATOR . 'warmup_rolling_state.json');
        $this->lockFile  = $lockFile ?? ($runtime . DIRECTORY_SEPARATOR . 'warmup_rolling.lock');
    }

    /**
     * Daftar strategi yang didukung.
     *
     * @return string[]
     */
    public static function getSupportedStrategies(): array
    {
        return [
            self::STRATEGY_RSI,
            self::STRATEGY_BOLLINGER,
            self::STRATEGY_STOCHASTIC,
            self::STRATEGY_FIBONACCI,
            self::STRATEGY_CANDLESTICK,
            self::STRATEGY_MOVING_AVERAGE,
            self::STRATEGY_DOUBLE_BOTTOM,
            self::STRATEGY_TRIPLE_BOTTOM,
            self::STRATEGY_BULLISH_PATTERN,
            self::STRATEGY_CONFLUENCE,
            self::STRATEGY_SELL_SIGNALS,
            self::STRATEGY_CRYPTO_CONFLUENCE,
            self::STRATEGY_CRYPTO_PATTERNS,
        ];
    }

    /**
     * Bangun antrean rolling terurut:
     * Prioritas 1: semua strategi saham TF 1D (24), lalu 4H (4), lalu 2H (2), lalu 1H (1),
     * diselingi strategi crypto agar setiap strategi utama cepat ter-cache setelah data sync.
     *
     * @return array<int, array{strategy: string, timeframe: int|string, useLearned: bool}>
     */
    public function getRollingQueue(): array
    {
        $queue = [];
        $stockStrategies = [
            self::STRATEGY_RSI,
            self::STRATEGY_BOLLINGER,
            self::STRATEGY_CONFLUENCE,
            self::STRATEGY_STOCHASTIC,
            self::STRATEGY_FIBONACCI,
            self::STRATEGY_CANDLESTICK,
            self::STRATEGY_MOVING_AVERAGE,
            self::STRATEGY_DOUBLE_BOTTOM,
            self::STRATEGY_TRIPLE_BOTTOM,
            self::STRATEGY_BULLISH_PATTERN,
            self::STRATEGY_SELL_SIGNALS,
        ];

        foreach (self::STOCK_TIMEFRAMES as $tf) {
            foreach ($stockStrategies as $strat) {
                $queue[] = [
                    'strategy'   => $strat,
                    'timeframe'  => $tf,
                    'useLearned' => false,
                ];
            }
        }

        foreach (self::CRYPTO_TIMEFRAMES as $ctf) {
            $queue[] = [
                'strategy'   => self::STRATEGY_CRYPTO_CONFLUENCE,
                'timeframe'  => $ctf,
                'useLearned' => false,
            ];
            $queue[] = [
                'strategy'   => self::STRATEGY_CRYPTO_PATTERNS,
                'timeframe'  => $ctf,
                'useLearned' => false,
            ];
        }

        return $queue;
    }

    /**
     * Turunkan prioritas CPU proses warmup (nice +10) pada OS Unix/Linux agar tidak mengganggu web request.
     */
    public static function applyLowCpuPriority(): void
    {
        static $applied = false;
        if ($applied || PHP_SAPI !== 'cli') {
            return;
        }
        $applied = true;
        if (function_exists('proc_nice')) {
            @proc_nice(10);
        }
    }

    /**
     * Deteksi jumlah core CPU server (fallback 2 jika tidak terbaca).
     */
    public static function getCpuCores(): int
    {
        static $cores = null;
        if ($cores !== null) {
            return $cores;
        }
        $detected = 2;
        if (is_readable('/proc/cpuinfo')) {
            $info = @file_get_contents('/proc/cpuinfo');
            if (is_string($info)) {
                $matches = preg_match_all('/^processor\s*:/m', $info);
                if ($matches > 0) {
                    $detected = $matches;
                }
            }
        } elseif (PHP_OS_FAMILY === 'Windows') {
            $env = getenv('NUMBER_OF_PROCESSORS');
            if ($env !== false && (int) $env > 0) {
                $detected = (int) $env;
            }
        }
        return $cores = max(1, $detected);
    }

    /**
     * Ambil CPU load average 1 menit (hanya tersedia di Unix/Linux).
     */
    public static function getCurrentLoadAverage1m(): ?float
    {
        if (!function_exists('sys_getloadavg')) {
            return null;
        }
        $avg = @sys_getloadavg();
        if (!is_array($avg) || !isset($avg[0])) {
            return null;
        }
        return (float) $avg[0];
    }

    /**
     * Cek apakah beban CPU server saat ini melewati batas aman untuk background warmup.
     *
     * @param float|null $maxLoad null/0 = auto (max(2.0, cores * 1.25)); < 0 = nonaktifkan guard
     */
    public static function isLoadTooHigh(?float $maxLoad = null): bool
    {
        if ($maxLoad !== null && $maxLoad < 0) {
            return false;
        }
        $load = self::getCurrentLoadAverage1m();
        if ($load === null) {
            return false;
        }
        $threshold = ($maxLoad !== null && $maxLoad > 0) ? $maxLoad : max(2.0, self::getCpuCores() * 1.25);
        return $load >= $threshold;
    }

    /**
     * Jalankan 1 slot berikutnya secara rolling (dengan file lock agar tidak bertumpuk di cron).
     * Otomatis melewati slot yang sudah Cache HIT kecuali $force = true.
     *
     * @param array{maxLoad?: float|null} $options
     * @return array<string, mixed>
     */
    public function runNext(bool $force = false, array $options = []): array
    {
        self::applyLowCpuPriority();

        $maxLoad = isset($options['maxLoad']) ? (float) $options['maxLoad'] : null;
        if (!$force && self::isLoadTooHigh($maxLoad)) {
            $load = self::getCurrentLoadAverage1m() ?? 0.0;
            $threshold = ($maxLoad !== null && $maxLoad > 0) ? $maxLoad : max(2.0, self::getCpuCores() * 1.25);
            return [
                'status'   => 'skipped_high_load',
                'load'     => round($load, 2),
                'max_load' => round($threshold, 2),
                'message'  => sprintf('Beban CPU server tinggi (load %.2f >= batas %.2f), warmup ditunda.', $load, $threshold),
            ];
        }

        $lockHandle = @fopen($this->lockFile, 'c+');
        if ($lockHandle === false) {
            return ['status' => 'error', 'message' => 'Tidak dapat membuka lock file: ' . $this->lockFile];
        }

        if (!@flock($lockHandle, LOCK_EX | LOCK_NB)) {
            @fclose($lockHandle);
            return ['status' => 'skipped_locked', 'message' => 'Proses warmup lain masih berjalan.'];
        }

        try {
            $queue = $this->getRollingQueue();
            $total = count($queue);
            if ($total === 0) {
                return ['status' => 'empty', 'message' => 'Antrean rolling kosong.'];
            }

            $state  = $this->readState();
            $cursor = ((int) ($state['cursor'] ?? 0)) % $total;
            $cache  = Yii::$app->cache;

            $selectedIndex = null;
            $selectedSlot  = null;
            $selectedKey   = null;
            $skippedHits   = 0;

            for ($offset = 0; $offset < $total; $offset++) {
                $idx  = ($cursor + $offset) % $total;
                $slot = $queue[$idx];
                $key  = $this->buildSlotCacheKey($slot);
                if ($force || $cache === null || $cache->get($key) === false) {
                    $selectedIndex = $idx;
                    $selectedSlot  = $slot;
                    $selectedKey   = $key;
                    break;
                }
                $skippedHits++;
            }

            if ($selectedSlot === null) {
                $nextCursor = ($cursor + 1) % $total;
                $this->writeState([
                    'cursor'          => $nextCursor,
                    'last_run_at'     => time(),
                    'last_status'     => 'all_cached',
                    'last_slot'       => $queue[$cursor],
                    'last_elapsed_ms' => 0.0,
                ]);
                return [
                    'status'       => 'all_cached',
                    'skipped_hits' => $skippedHits,
                    'total_slots'  => $total,
                    'next_cursor'  => $nextCursor,
                ];
            }

            $result = $this->warmSlot($selectedSlot, $force, [
                'precomputedCacheKey' => $selectedKey,
                'gc'                  => true,
            ]);
            $nextCursor = ($selectedIndex + 1) % $total;

            $this->writeState([
                'cursor'          => $nextCursor,
                'last_run_at'     => time(),
                'last_status'     => $result['status'],
                'last_slot'       => $selectedSlot,
                'last_elapsed_ms' => $result['elapsed_ms'],
            ]);

            $result['slot_index']   = $selectedIndex;
            $result['total_slots']  = $total;
            $result['skipped_hits'] = $skippedHits;
            $result['next_cursor']  = $nextCursor;

            return $result;
        } finally {
            @flock($lockHandle, LOCK_UN);
            @fclose($lockHandle);
        }
    }

    /**
     * Warmup satu strategi (semua timeframe atau timeframe spesifik).
     *
     * @return array<int, array<string, mixed>>
     */
    public function runStrategy(string $strategy, $timeframe = null, bool $useLearned = false, bool $force = false): array
    {
        $queue = array_values(array_filter(
            $this->getRollingQueue(),
            static function (array $slot) use ($strategy, $timeframe): bool {
                if ($slot['strategy'] !== $strategy) {
                    return false;
                }
                if ($timeframe !== null && (string) $slot['timeframe'] !== (string) $timeframe) {
                    return false;
                }
                return true;
            }
        ));

        if ($queue === [] && in_array($strategy, self::getSupportedStrategies(), true) && $timeframe !== null) {
            $queue[] = [
                'strategy'   => $strategy,
                'timeframe'  => $timeframe,
                'useLearned' => $useLearned,
            ];
        }

        $results = [];
        foreach ($queue as $slot) {
            $slot['useLearned'] = $useLearned;
            $results[] = $this->warmSlot($slot, $force);
        }

        return $results;
    }

    /**
     * Cek apakah slot sudah ada di cache untuk versi data saat ini.
     *
     * @param array{strategy: string, timeframe: int|string, useLearned?: bool} $slot
     */
    public function isSlotCached(array $slot): bool
    {
        $cache = Yii::$app->cache;
        if ($cache === null) {
            return false;
        }
        $key = $this->buildSlotCacheKey($slot);
        return $cache->get($key) !== false;
    }

    /**
     * Status ringkas seluruh antrean warmup (HIT vs MISS).
     *
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        $queue = $this->getRollingQueue();
        $hit = 0;
        $miss = 0;
        $items = [];

        foreach ($queue as $idx => $slot) {
            $cached = $this->isSlotCached($slot);
            if ($cached) {
                $hit++;
            } else {
                $miss++;
            }
            $items[] = [
                'index'      => $idx,
                'strategy'   => $slot['strategy'],
                'timeframe'  => $slot['timeframe'],
                'useLearned' => (bool) ($slot['useLearned'] ?? false),
                'cached'     => $cached,
            ];
        }

        return [
            'total'  => count($queue),
            'cached' => $hit,
            'missed' => $miss,
            'state'  => $this->readState(),
            'items'  => $items,
        ];
    }

    /**
     * Eksekusi warmup untuk 1 slot dan simpan ke cache.
     *
     * @param array{strategy: string, timeframe: int|string, useLearned?: bool} $slot
     * @param array{precomputedCacheKey?: string|null, gc?: bool} $options
     * @return array<string, mixed>
     */
    public function warmSlot(array $slot, bool $force = false, array $options = []): array
    {
        self::applyLowCpuPriority();
        $started = microtime(true);
        $cache = Yii::$app->cache;
        $strategy   = (string) $slot['strategy'];
        $tf         = $slot['timeframe'];
        $useLearned = (bool) ($slot['useLearned'] ?? false);

        if ($cache !== null && !$force) {
            $key = !empty($options['precomputedCacheKey'])
                ? (string) $options['precomputedCacheKey']
                : $this->buildSlotCacheKey($slot);
            if ($cache->get($key) !== false) {
                return [
                    'status'     => 'cache_hit',
                    'strategy'   => $strategy,
                    'timeframe'  => $tf,
                    'useLearned' => $useLearned,
                    'cache_key'  => $key,
                    'count'      => null,
                    'elapsed_ms' => round((microtime(true) - $started) * 1000, 1),
                ];
            }
        }

        try {
            [$cacheKey, $payload, $count] = $this->computeSlot($strategy, $tf, $useLearned);
            if ($cache !== null) {
                $cache->set($cacheKey, $payload, ScannerCacheService::DEFAULT_TTL);
            }
            unset($payload);
            if (!empty($options['gc'])) {
                gc_collect_cycles();
            }

            return [
                'status'     => 'warmed',
                'strategy'   => $strategy,
                'timeframe'  => $tf,
                'useLearned' => $useLearned,
                'cache_key'  => $cacheKey,
                'count'      => $count,
                'elapsed_ms' => round((microtime(true) - $started) * 1000, 1),
            ];
        } catch (\Throwable $e) {
            Yii::error("Warmup gagal [{$strategy} tf={$tf}]: " . $e->getMessage(), 'app\services\warmup');
            return [
                'status'     => 'error',
                'strategy'   => $strategy,
                'timeframe'  => $tf,
                'useLearned' => $useLearned,
                'error'      => $e->getMessage(),
                'elapsed_ms' => round((microtime(true) - $started) * 1000, 1),
            ];
        }
    }

    /**
     * Bangun cache key yang 100% identik dengan web controller.
     *
     * @param array{strategy: string, timeframe: int|string, useLearned?: bool} $slot
     */
    public function buildSlotCacheKey(array $slot): string
    {
        $strategy   = (string) $slot['strategy'];
        $tf         = $slot['timeframe'];
        $useLearned = (bool) ($slot['useLearned'] ?? false);

        return match ($strategy) {
            self::STRATEGY_RSI             => $this->rsiMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_BOLLINGER       => $this->bbMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_STOCHASTIC      => $this->stochMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_FIBONACCI       => $this->fibMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_CANDLESTICK     => $this->candleMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_MOVING_AVERAGE  => $this->maMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_DOUBLE_BOTTOM   => $this->dbMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_TRIPLE_BOTTOM   => $this->tbMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_BULLISH_PATTERN => $this->bpMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_CONFLUENCE      => $this->confluenceMeta((int) $tf, $useLearned)['cacheKey'],
            self::STRATEGY_SELL_SIGNALS    => $this->sellSignalsCacheKey((int) $tf),
            self::STRATEGY_CRYPTO_CONFLUENCE => ScannerCacheService::buildCryptoCacheKey('confluence', [
                'timeframe' => (string) $tf,
                'strategy'  => 'all',
                'minScore'  => 0,
                'minRr'     => 0.0,
                'search'    => '',
            ], (string) $tf),
            self::STRATEGY_CRYPTO_PATTERNS => ScannerCacheService::buildCryptoCacheKey('bullish_patterns', [
                'timeframe'     => (string) $tf,
                'patternType'   => CryptoBullishPatternService::PATTERN_ALL,
                'status'        => '',
                'minConfidence' => 0,
                'minRr'         => 0.0,
                'search'        => '',
            ], (string) $tf),
            default => throw new \InvalidArgumentException("Strategi warmup tidak dikenal: {$strategy}"),
        };
    }

    /**
     * Hitung hasil scan dan kembalikan [cacheKey, payload, itemCount].
     *
     * @return array{0: string, 1: mixed, 2: int}
     */
    private function computeSlot(string $strategy, $tf, bool $useLearned): array
    {
        return match ($strategy) {
            self::STRATEGY_RSI             => $this->computeRsi((int) $tf, $useLearned),
            self::STRATEGY_BOLLINGER       => $this->computeBollinger((int) $tf, $useLearned),
            self::STRATEGY_STOCHASTIC      => $this->computeStochastic((int) $tf, $useLearned),
            self::STRATEGY_FIBONACCI       => $this->computeFibonacci((int) $tf, $useLearned),
            self::STRATEGY_CANDLESTICK     => $this->computeCandlestick((int) $tf, $useLearned),
            self::STRATEGY_MOVING_AVERAGE  => $this->computeMovingAverage((int) $tf, $useLearned),
            self::STRATEGY_DOUBLE_BOTTOM   => $this->computeDoubleBottom((int) $tf, $useLearned),
            self::STRATEGY_TRIPLE_BOTTOM   => $this->computeTripleBottom((int) $tf, $useLearned),
            self::STRATEGY_BULLISH_PATTERN => $this->computeBullishPattern((int) $tf, $useLearned),
            self::STRATEGY_CONFLUENCE      => $this->computeConfluence((int) $tf, $useLearned),
            self::STRATEGY_SELL_SIGNALS    => $this->computeSellSignals((int) $tf),
            self::STRATEGY_CRYPTO_CONFLUENCE => $this->computeCryptoConfluence((string) $tf),
            self::STRATEGY_CRYPTO_PATTERNS   => $this->computeCryptoPatterns((string) $tf),
            default => throw new \InvalidArgumentException("Strategi warmup tidak dikenal: {$strategy}"),
        };
    }

    private function rsiMeta(int $tf, bool $useLearned): array
    {
        $defaults      = Yii::$app->params['rsiDefaults'] ?? [];
        $lookback      = $tf === 2 ? 168 : ($defaults['lookback'] ?? 150);
        $minSeparation = $tf === 2 ? 4 : ($tf === 4 ? 3 : ($tf === 1 ? 6 : ($defaults['minSeparation'] ?? 5)));
        $maxSeparation = $tf === 2 ? 24 : ($tf === 4 ? 18 : ($tf === 1 ? 36 : ($defaults['maxSeparation'] ?? 30)));
        $tolerance     = $tf === 2 ? 2.5 : ($defaults['tolerance'] ?? 3.0);
        $necklineMin   = $tf === 2 ? 2.5 : ($defaults['necklineMin'] ?? 2.0);
        $rsiPeriod     = $defaults['rsiPeriod'] ?? 14;
        $maxRsi        = $defaults['maxRsiForBottom'] ?? 40.0;

        $learner = new RsiLearningService();
        $periodOverrides = $useLearned ? $learner->getLearnedPeriodMap($tf) : [];
        $tpOverrides     = $useLearned ? $learner->getLearnedTpOverrideMap($tf) : [];
        $learnedHash     = $useLearned ? md5(json_encode([$periodOverrides, $tpOverrides])) : '0';

        $args = [$tf, $lookback, $tolerance, $rsiPeriod, $maxRsi, $minSeparation, $maxSeparation, $necklineMin, $learnedHash];
        return [
            'cacheKey'        => ScannerCacheService::buildCacheKey('rsi_scan', $args, $tf),
            'lookback'        => $lookback,
            'tolerance'       => $tolerance,
            'rsiPeriod'       => $rsiPeriod,
            'maxRsi'          => $maxRsi,
            'minSeparation'   => $minSeparation,
            'maxSeparation'   => $maxSeparation,
            'necklineMin'     => $necklineMin,
            'periodOverrides' => $periodOverrides,
            'tpOverrides'     => $tpOverrides,
        ];
    }

    private function computeRsi(int $tf, bool $useLearned): array
    {
        $m = $this->rsiMeta($tf, $useLearned);
        $results = (new RsiDoubleBottomService())->scanAll(
            $tf,
            $m['lookback'],
            $m['tolerance'],
            $m['rsiPeriod'],
            $m['maxRsi'],
            $m['minSeparation'],
            $m['maxSeparation'],
            $m['necklineMin'],
            $m['periodOverrides'],
            $m['tpOverrides']
        );
        return [$m['cacheKey'], $results, count($results)];
    }

    private function bbMeta(int $tf, bool $useLearned): array
    {
        $params = [
            'strategy'   => 'all',
            'minRr'      => 0.0,
            'minConf'    => 0,
            'exchange'   => '',
            'sector'     => '',
            'symbol'     => '',
            'timeframe'  => $tf,
            'period'     => 20,
            'multiplier' => 2.0,
            'lookback'   => 80,
            'useLearned' => $useLearned,
            'sort'       => 'rr',
        ];
        $learnedOverrides = $useLearned ? (new BbLearningService())->getLearnedOverrideMap($tf) : [];
        $cacheArgs = array_merge($params, [
            'learnedHash' => $useLearned ? md5(json_encode($learnedOverrides)) : '0',
        ]);
        return [
            'cacheKey'         => ScannerCacheService::buildCacheKey('bb_scan', $cacheArgs, $tf),
            'params'           => $params,
            'learnedOverrides' => $learnedOverrides,
        ];
    }

    private function computeBollinger(int $tf, bool $useLearned): array
    {
        $m = $this->bbMeta($tf, $useLearned);
        $results = (new BollingerBandService())->scanAll(array_merge($m['params'], [
            'learnedOverrides' => $m['learnedOverrides'],
        ]));
        usort($results, static fn ($a, $b) => ($b['rr_ratio'] <=> $a['rr_ratio']));

        [$symbols, $tvSymbols] = $this->extractSymbols($results);
        $stats = [
            'total'                  => count($results),
            'buyCount'               => 0,
            'shakeoutCount'          => 0,
            'quick3PctCount'         => 0,
            'fibPocketCount'         => 0,
            'meanReversionCount'     => 0,
            'trendContinuationCount' => 0,
            'squeezeCount'           => 0,
            'sellCount'              => 0,
        ];
        foreach ($results as $r) {
            if (in_array($r['action'], [BollingerBandService::ACTION_BUY, BollingerBandService::ACTION_STRONG_BUY], true)) {
                $stats['buyCount']++;
            }
            if (!empty($r['is_shakeout_low']) || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_SHAKEOUT_BUY || ($r['sweep_score'] ?? 0) >= 70) {
                $stats['shakeoutCount']++;
            }
            if (!empty($r['is_quick_rebound'])) {
                $stats['quick3PctCount']++;
            }
            if (!empty($r['is_golden_pocket'])) {
                $stats['fibPocketCount']++;
            }
            if (($r['strategy_type'] ?? '') === BollingerBandService::STRATEGY_MEAN_REVERSION || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_LOWER_BOUNCE) {
                $stats['meanReversionCount']++;
            }
            if (($r['strategy_type'] ?? '') === BollingerBandService::STRATEGY_TREND_CONTINUATION || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_TREND_BUY || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_WALKING_UPPER) {
                $stats['trendContinuationCount']++;
            }
            if (($r['strategy_type'] ?? '') === BollingerBandService::STRATEGY_SQUEEZE_BREAKOUT || ($r['signal'] ?? '') === BollingerBandService::SIGNAL_SQUEEZE_BREAKOUT || !empty($r['is_squeeze'])) {
                $stats['squeezeCount']++;
            }
            if (in_array($r['action'], [BollingerBandService::ACTION_SELL, BollingerBandService::ACTION_TAKE_PROFIT], true)) {
                $stats['sellCount']++;
            }
        }

        return [$m['cacheKey'], [
            'results'   => $results,
            'symbols'   => $symbols,
            'tvSymbols' => $tvSymbols,
            'stats'     => $stats,
        ], count($results)];
    }

    private function stochMeta(int $tf, bool $useLearned): array
    {
        $params = [
            'strategy'   => 'all',
            'timeframe'  => $tf,
            'minRr'      => 0.0,
            'minConf'    => 0,
            'exchange'   => '',
            'sector'     => 'all',
            'symbol'     => '',
            'sort'       => 'confidence_desc',
            'periodK'    => 14,
            'smoothK'    => 3,
            'periodD'    => 3,
            'lookback'   => 80,
            'useLearned' => $useLearned,
        ];
        $learnedOverrides = $useLearned ? (new StochLearningService())->getLearnedOverrideMap($tf) : [];
        $cacheArgs = array_merge($params, [
            'learnedHash' => $useLearned ? md5(json_encode($learnedOverrides)) : '0',
        ]);
        return [
            'cacheKey'         => ScannerCacheService::buildCacheKey('stochastic', $cacheArgs, $tf),
            'params'           => $params,
            'learnedOverrides' => $learnedOverrides,
        ];
    }

    private function computeStochastic(int $tf, bool $useLearned): array
    {
        $m = $this->stochMeta($tf, $useLearned);
        $results = (new StochasticService())->scanAll(array_merge($m['params'], [
            'learnedOverrides' => $m['learnedOverrides'],
        ]));
        return [$m['cacheKey'], $results, count($results)];
    }

    private function fibMeta(int $tf, bool $useLearned): array
    {
        $params = [
            'strategy'      => 'all',
            'minRr'         => 0.0,
            'minConf'       => 0,
            'exchange'      => '',
            'sector'        => '',
            'symbol'        => '',
            'timeframe'     => $tf,
            'swingLookback' => FibonacciService::DEFAULT_LOOKBACK,
            'sort'          => 'rr',
            'useLearned'    => $useLearned,
        ];
        $learnedOverrides = $useLearned ? (new FibLearningService())->getLearnedOverrideMap($tf) : [];
        $cacheArgs = array_merge($params, [
            'learnedHash' => $useLearned ? md5((string) json_encode($learnedOverrides)) : '0',
        ]);
        return [
            'cacheKey'         => ScannerCacheService::buildCacheKey('fib_scan', $cacheArgs, $tf),
            'params'           => $params,
            'learnedOverrides' => $learnedOverrides,
        ];
    }

    private function computeFibonacci(int $tf, bool $useLearned): array
    {
        $m = $this->fibMeta($tf, $useLearned);
        $results = (new FibonacciService())->scanAll(array_merge($m['params'], [
            'learnedOverrides' => $m['learnedOverrides'],
        ]));
        usort($results, static fn ($a, $b) => ($b['rr_ratio'] <=> $a['rr_ratio']));

        [$symbols, $tvSymbols] = $this->extractSymbols($results);
        $stats = [
            'total'              => count($results),
            'goldenPocketCount'  => 0,
            'shakeoutCount'      => 0,
            'quickReboundCount'  => 0,
            'buyCount'           => 0,
            'targetReachedCount' => 0,
            'breakdownCount'     => 0,
        ];
        foreach ($results as $r) {
            if ($r['signal'] === FibonacciService::SIGNAL_GOLDEN_POCKET) {
                $stats['goldenPocketCount']++;
            }
            if (!empty($r['is_shakeout_low']) || ($r['signal'] ?? '') === FibonacciService::SIGNAL_SHAKEOUT_LOW) {
                $stats['shakeoutCount']++;
            }
            if (!empty($r['is_quick_rebound'])) {
                $stats['quickReboundCount']++;
            }
            if ($r['action'] === 'BUY') {
                $stats['buyCount']++;
            }
            if ($r['signal'] === FibonacciService::SIGNAL_TARGET_REACHED) {
                $stats['targetReachedCount']++;
            }
            if ($r['signal'] === FibonacciService::SIGNAL_FIB_BREAKDOWN) {
                $stats['breakdownCount']++;
            }
        }

        return [$m['cacheKey'], [
            'results'   => $results,
            'symbols'   => $symbols,
            'tvSymbols' => $tvSymbols,
            'stats'     => $stats,
        ], count($results)];
    }

    private function candleMeta(int $tf, bool $useLearned): array
    {
        $params = [
            'timeframe'           => $tf,
            'preset'              => '',
            'pattern'             => 'all',
            'volume_filter'       => 'all',
            'action'              => 'all',
            'confirmation_status' => 'all',
            'min_score'           => 0,
            'quick_only'          => false,
            'symbol'              => '',
            'sector'              => '',
            'exchange'            => '',
            'sort'                => 'confidence_desc',
            'useLearned'          => $useLearned,
        ];
        $learnedOverrides = $useLearned ? (new CandlestickLearningService())->getLearnedOverrideMap($tf) : [];
        $cacheArgs = array_merge($params, [
            'learnedHash' => $useLearned ? md5((string) json_encode($learnedOverrides)) : '0',
        ]);
        return [
            'cacheKey'         => ScannerCacheService::buildCacheKey('candle_scan', $cacheArgs, $tf),
            'params'           => $params,
            'learnedOverrides' => $learnedOverrides,
        ];
    }

    private function computeCandlestick(int $tf, bool $useLearned): array
    {
        $m = $this->candleMeta($tf, $useLearned);
        $results = (new CandlestickService())->scanAll(array_merge($m['params'], [
            'learnedOverrides' => $m['learnedOverrides'],
        ]));
        usort($results, static fn ($a, $b) => ($b['confidence_score'] ?? 0) <=> ($a['confidence_score'] ?? 0));

        [$symbols, $tvSymbols] = $this->extractSymbols($results);
        $stats = [
            'total'             => count($results),
            'buyCount'          => 0,
            'surgeCount'        => 0,
            'supportiveCount'   => 0,
            'hammerCount'       => 0,
            'shakeoutCount'     => 0,
            'engulfingCount'    => 0,
            'marubozuCount'     => 0,
            'dojiCount'         => 0,
            'sellCount'         => 0,
            'quickReboundCount' => 0,
        ];
        foreach ($results as $r) {
            if (in_array($r['action'], [CandlestickService::ACTION_BUY, CandlestickService::ACTION_STRONG_BUY], true)) {
                $stats['buyCount']++;
            }
            if ($r['volume_status'] === CandlestickService::VOL_SURGE) {
                $stats['surgeCount']++;
            }
            if (!empty($r['volume_supports_bullish'])) {
                $stats['supportiveCount']++;
            }
            if (!empty($r['is_quick_rebound'])) {
                $stats['quickReboundCount']++;
            }
            if ($r['pattern_code'] === CandlestickService::PATTERN_SHAKEOUT_LOW) {
                $stats['shakeoutCount']++;
            }
            if (in_array($r['pattern_code'], [CandlestickService::PATTERN_HAMMER, CandlestickService::PATTERN_INVERTED_HAMMER], true)) {
                $stats['hammerCount']++;
            }
            if (in_array($r['pattern_code'], [CandlestickService::PATTERN_BULLISH_ENGULFING, CandlestickService::PATTERN_BEARISH_ENGULFING], true)) {
                $stats['engulfingCount']++;
            }
            if (in_array($r['pattern_code'], [CandlestickService::PATTERN_BULLISH_MARUBOZU, CandlestickService::PATTERN_BEARISH_MARUBOZU], true)) {
                $stats['marubozuCount']++;
            }
            if ($r['pattern_code'] === CandlestickService::PATTERN_DOJI) {
                $stats['dojiCount']++;
            }
            if (in_array($r['action'], [CandlestickService::ACTION_SELL, CandlestickService::ACTION_STRONG_SELL], true)) {
                $stats['sellCount']++;
            }
        }

        return [$m['cacheKey'], [
            'results'   => $results,
            'symbols'   => $symbols,
            'tvSymbols' => $tvSymbols,
            'stats'     => $stats,
        ], count($results)];
    }

    private function maMeta(int $tf, bool $useLearned): array
    {
        $params = [
            'maPair'     => MovingAverageService::PAIR_20_50,
            'maType'     => 'sma',
            'strategy'   => 'all',
            'minRr'      => 0.0,
            'exchange'   => '',
            'sector'     => '',
            'symbol'     => '',
            'timeframe'  => $tf,
            'sort'       => 'rr',
            'useLearned' => $useLearned,
        ];
        $learnedOverrides = $useLearned ? (new MaLearningService())->getLearnedOverrideMap($tf) : [];
        $cacheParams = $params;
        $cacheParams['learnedHash'] = $useLearned ? md5((string) json_encode($learnedOverrides)) : '0';
        return [
            'cacheKey'         => ScannerCacheService::buildCacheKey('ma_scan', $cacheParams, $tf),
            'params'           => $params,
            'learnedOverrides' => $learnedOverrides,
        ];
    }

    private function computeMovingAverage(int $tf, bool $useLearned): array
    {
        $m = $this->maMeta($tf, $useLearned);
        $results = (new MovingAverageService())->scanAll(array_merge($m['params'], [
            'learnedOverrides' => $m['learnedOverrides'],
        ]));
        usort($results, static fn ($a, $b) => ($b['rr_ratio'] <=> $a['rr_ratio']));

        [$symbols, $tvSymbols] = $this->extractSymbols($results);
        $stats = [
            'total'             => count($results),
            'buyCount'          => 0,
            'pullbackCount'     => 0,
            'candleBounceCount' => 0,
            'volumeSurgeCount'  => 0,
            'shakeoutCount'     => 0,
            'sellCount'         => 0,
        ];
        foreach ($results as $r) {
            if ($r['action'] === 'BUY') {
                $stats['buyCount']++;
            }
            if ($r['signal'] === MovingAverageService::SIGNAL_PULLBACK_BUY) {
                $stats['pullbackCount']++;
            }
            if (!empty($r['is_shakeout_low']) || ($r['signal'] ?? '') === MovingAverageService::SIGNAL_SHAKEOUT_BUY) {
                $stats['shakeoutCount']++;
            }
            if (!empty($r['candle_pattern']) && ($r['candle_signal'] ?? '') === 'BULLISH') {
                $stats['candleBounceCount']++;
            }
            if (($r['rvol'] ?? 0) >= 1.5) {
                $stats['volumeSurgeCount']++;
            }
            if ($r['action'] === 'SELL' || $r['action'] === 'TAKE_PROFIT') {
                $stats['sellCount']++;
            }
        }

        return [$m['cacheKey'], [
            'results'   => $results,
            'symbols'   => $symbols,
            'tvSymbols' => $tvSymbols,
            'stats'     => $stats,
        ], count($results)];
    }

    private function dbMeta(int $tf, bool $useLearned): array
    {
        $lookback         = DoubleBottomService::DEFAULT_LOOKBACK;
        $tolerance        = DoubleBottomService::DEFAULT_TOLERANCE;
        $minSeparation    = DoubleBottomService::DEFAULT_MIN_SEPARATION;
        $maxSeparation    = (int) floor($lookback / 2);
        $breakoutOnly     = false;
        $minConfidence    = 0;
        $necklineMinDepth = DoubleBottomService::NECKLINE_MIN_DEPTH;
        $statusFilter     = 'all';
        $minRr            = 0.0;
        $volOnly          = false;

        $learner         = new DoubleBottomLearningService();
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($tf) : [];
        $tpOverrides     = $useLearned ? $learner->getLearnedTpOverrideMap($tf) : [];
        $learnedHash     = $useLearned ? md5(json_encode([$configOverrides, $tpOverrides])) : '0';

        $args = [$tf, $lookback, $tolerance, $minSeparation, $maxSeparation, $breakoutOnly, $minConfidence, $necklineMinDepth, $statusFilter, $minRr, $volOnly, $learnedHash];
        return [
            'cacheKey'         => ScannerCacheService::buildCacheKey('double_bottom', $args, $tf),
            'lookback'         => $lookback,
            'tolerance'        => $tolerance,
            'minSeparation'    => $minSeparation,
            'maxSeparation'    => $maxSeparation,
            'breakoutOnly'     => $breakoutOnly,
            'minConfidence'    => $minConfidence,
            'necklineMinDepth' => $necklineMinDepth,
            'statusFilter'     => $statusFilter,
            'minRr'            => $minRr,
            'volOnly'          => $volOnly,
            'configOverrides'  => $configOverrides,
            'tpOverrides'      => $tpOverrides,
        ];
    }

    private function computeDoubleBottom(int $tf, bool $useLearned): array
    {
        $m = $this->dbMeta($tf, $useLearned);
        $results = (new DoubleBottomService())->scanAll(
            $tf,
            $m['lookback'],
            $m['tolerance'],
            $m['minSeparation'],
            $m['maxSeparation'],
            $m['breakoutOnly'],
            $m['minConfidence'],
            $m['necklineMinDepth'],
            $m['statusFilter'],
            $m['minRr'],
            $m['volOnly'],
            $m['configOverrides'],
            $m['tpOverrides']
        );
        return [$m['cacheKey'], $results, count($results)];
    }

    private function tbMeta(int $tf, bool $useLearned): array
    {
        $lookback         = TripleBottomService::DEFAULT_LOOKBACK;
        $tolerance        = TripleBottomService::DEFAULT_TOLERANCE;
        $minSeparation    = TripleBottomService::DEFAULT_MIN_SEPARATION;
        $maxSeparation    = null;
        $breakoutOnly     = false;
        $minConfidence    = 0;
        $necklineMinDepth = TripleBottomService::NECKLINE_MIN_DEPTH;
        $statusFilter     = 'all';
        $minRr            = 0.0;
        $volOnly          = false;
        $patternType      = TripleBottomService::PATTERN_ALL;
        $riskFilter       = TripleBottomService::RISK_ALL;

        $learner         = new TripleBottomLearningService();
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($tf) : [];
        $tpOverrides     = $useLearned ? $learner->getLearnedTpOverrideMap($tf) : [];
        $learnedHash     = $useLearned ? md5(json_encode([$configOverrides, $tpOverrides])) : '0';

        $args = [$tf, $lookback, $tolerance, $minSeparation, $maxSeparation, $breakoutOnly, $minConfidence, $necklineMinDepth, $statusFilter, $minRr, $volOnly, $patternType, $riskFilter, $learnedHash];
        return [
            'cacheKey'         => ScannerCacheService::buildCacheKey('triple_bottom', $args, $tf),
            'lookback'         => $lookback,
            'tolerance'        => $tolerance,
            'minSeparation'    => $minSeparation,
            'maxSeparation'    => $maxSeparation,
            'breakoutOnly'     => $breakoutOnly,
            'minConfidence'    => $minConfidence,
            'necklineMinDepth' => $necklineMinDepth,
            'statusFilter'     => $statusFilter,
            'minRr'            => $minRr,
            'volOnly'          => $volOnly,
            'patternType'      => $patternType,
            'riskFilter'       => $riskFilter,
            'configOverrides'  => $configOverrides,
            'tpOverrides'      => $tpOverrides,
        ];
    }

    private function computeTripleBottom(int $tf, bool $useLearned): array
    {
        $m = $this->tbMeta($tf, $useLearned);
        $results = (new TripleBottomService())->scanAll(
            $tf,
            $m['lookback'],
            $m['tolerance'],
            $m['minSeparation'],
            $m['maxSeparation'],
            $m['breakoutOnly'],
            $m['minConfidence'],
            $m['necklineMinDepth'],
            $m['statusFilter'],
            $m['minRr'],
            $m['volOnly'],
            $m['patternType'],
            $m['riskFilter'],
            $m['configOverrides'],
            $m['tpOverrides']
        );
        return [$m['cacheKey'], $results, count($results)];
    }

    private function bpMeta(int $tf, bool $useLearned): array
    {
        $lookback     = BullishPatternService::DEFAULT_LOOKBACK;
        $patternType  = BullishPatternService::PATTERN_ALL;
        $statusFilter = 'all';
        $minRr        = 0.0;
        $breakoutOnly = false;
        $volOnly      = false;
        $riskFilter   = BullishPatternService::RISK_ALL;
        $minConf      = 0;

        $learner         = new BullishPatternLearningService();
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($tf) : [];
        $tpOverrides     = $useLearned ? $learner->getLearnedTpOverrideMap($tf) : [];
        $learnedHash     = $useLearned ? md5(json_encode([$configOverrides, $tpOverrides])) : '0';

        $args = [$tf, $lookback, $patternType, $statusFilter, $minRr, $breakoutOnly, $volOnly, $riskFilter, $minConf, $learnedHash];
        return [
            'cacheKey'        => ScannerCacheService::buildCacheKey('bullish_pattern', $args, $tf),
            'lookback'        => $lookback,
            'patternType'     => $patternType,
            'statusFilter'    => $statusFilter,
            'minRr'           => $minRr,
            'breakoutOnly'    => $breakoutOnly,
            'volOnly'         => $volOnly,
            'riskFilter'      => $riskFilter,
            'minConf'         => $minConf,
            'configOverrides' => $configOverrides,
            'tpOverrides'     => $tpOverrides,
        ];
    }

    private function computeBullishPattern(int $tf, bool $useLearned): array
    {
        $m = $this->bpMeta($tf, $useLearned);
        $results = (new BullishPatternService())->scanAll(
            $tf,
            $m['lookback'],
            $m['patternType'],
            $m['statusFilter'],
            $m['minRr'],
            $m['breakoutOnly'],
            $m['volOnly'],
            $m['riskFilter'],
            $m['minConf'],
            $m['configOverrides'],
            $m['tpOverrides']
        );
        return [$m['cacheKey'], $results, count($results)];
    }

    private function confluenceMeta(int $tf, bool $useLearned): array
    {
        $params = [
            'strategy'  => 'all',
            'timeframe' => $tf,
            'minScore'  => 0,
            'minRr'     => 0.0,
            'exchange'  => '',
            'sector'    => '',
            'symbol'    => '',
            'sort'      => 'score',
        ];
        $learner         = new ConfluenceLearningService();
        $configOverrides = $useLearned ? $learner->getLearnedConfigMap($tf) : [];
        $tpOverrides     = $useLearned ? $learner->getLearnedTpOverrideMap($tf) : [];

        $cacheParams = array_merge($params, [
            'useLearned'  => $useLearned ? 1 : 0,
            'learnedHash' => md5((string) json_encode([$configOverrides, $tpOverrides])),
        ]);
        return [
            'cacheKey'        => ScannerCacheService::buildCacheKey('confluence_scan', $cacheParams, $tf),
            'params'          => $params,
            'configOverrides' => $configOverrides,
            'tpOverrides'     => $tpOverrides,
        ];
    }

    private function computeConfluence(int $tf, bool $useLearned): array
    {
        $m = $this->confluenceMeta($tf, $useLearned);
        $results = (new MultiIndicatorStrategyService())->scanAll(array_merge($m['params'], [
            'configOverrides'    => $m['configOverrides'],
            'tpOverrides'        => $m['tpOverrides'],
            'includeChartSeries' => false,
        ]));
        usort($results, static fn ($a, $b) => ($b['confluence_score'] ?? 0) <=> ($a['confluence_score'] ?? 0));

        [$symbols, $tvSymbols] = $this->extractSymbols($results);
        $stats = [
            'total'             => count($results),
            'aPlusCount'        => 0,
            'strongBuyCount'    => 0,
            'buyCount'          => 0,
            'goldenPocketCount' => 0,
            'shakeoutCount'     => 0,
            'macdCrossCount'    => 0,
            'oversoldCount'     => 0,
        ];
        foreach ($results as $r) {
            if (!empty($r['is_a_plus_setup'])) {
                $stats['aPlusCount']++;
            }
            if ($r['action'] === MultiIndicatorStrategyService::ACTION_STRONG_BUY) {
                $stats['strongBuyCount']++;
            }
            if ($r['action'] === MultiIndicatorStrategyService::ACTION_BUY) {
                $stats['buyCount']++;
            }
            if (!empty($r['is_shakeout_low'])) {
                $stats['shakeoutCount']++;
            }
            if (!empty($r['in_golden_pocket'])) {
                $stats['goldenPocketCount']++;
            }
            if (($r['macd_cross'] ?? '') === 'BULLISH_CROSS') {
                $stats['macdCrossCount']++;
            }
            if (($r['rsi_status'] ?? '') === 'OVERSOLD') {
                $stats['oversoldCount']++;
            }
        }

        return [$m['cacheKey'], [
            'results'   => $results,
            'symbols'   => $symbols,
            'tvSymbols' => $tvSymbols,
            'stats'     => $stats,
        ], count($results)];
    }

    private function sellSignalsCacheKey(int $tf): string
    {
        $dataVersion = ScannerCacheService::getDataVersion($tf);
        return 'sell_signals_' . md5(json_encode([
            'ver' => $dataVersion,
            'tf'  => $tf,
            'min' => 1,
        ]));
    }

    private function computeSellSignals(int $tf): array
    {
        $stocks = Stock::find()->where(['active' => true])->orderBy('symbol')->all();
        $synthesisService = new StockStrategySynthesisService();
        $results = [];

        foreach ($stocks as $stock) {
            try {
                $eval = $synthesisService->evaluateStock($stock, 'all', ['timeframe' => $tf]);
                $exitSignals = $eval['exit_signals'] ?? ['active_sell_count' => 0, 'signals' => [], 'recommendation' => '', 'badge' => 'success'];
                $sellCount = (int) ($exitSignals['active_sell_count'] ?? 0);
                if ($sellCount < 1) {
                    continue;
                }
                $results[] = [
                    'stock'         => $stock,
                    'exit_signals'  => $exitSignals,
                    'sell_count'    => $sellCount,
                    'consensus'     => $eval['consensus'] ?? [],
                    'stats'         => $eval['stats'] ?? [],
                    'market_regime' => $eval['market_regime'] ?? 'NEUTRAL',
                ];
            } catch (\Throwable $e) {
                continue;
            }
        }

        usort($results, static fn ($a, $b) => $b['sell_count'] <=> $a['sell_count']);
        $totalScanned = count($stocks);

        return [$this->sellSignalsCacheKey($tf), [
            'results'      => $results,
            'totalScanned' => $totalScanned,
        ], count($results)];
    }

    private function computeCryptoConfluence(string $tf): array
    {
        $params = [
            'timeframe' => $tf,
            'strategy'  => 'all',
            'minScore'  => 0,
            'minRr'     => 0.0,
            'search'    => '',
        ];
        $cacheKey = ScannerCacheService::buildCryptoCacheKey('confluence', $params, $tf);
        $svc = new CryptoConfluenceService();
        $svc->init();
        $results = $svc->scanAll($params);

        return [$cacheKey, ['results' => $results], count($results)];
    }

    private function computeCryptoPatterns(string $tf): array
    {
        $params = [
            'timeframe'     => $tf,
            'patternType'   => CryptoBullishPatternService::PATTERN_ALL,
            'status'        => '',
            'minConfidence' => 0,
            'minRr'         => 0.0,
            'search'        => '',
        ];
        $cacheKey = ScannerCacheService::buildCryptoCacheKey('bullish_patterns', $params, $tf);
        $svc = new CryptoBullishPatternService();
        $svc->init();
        $results = $svc->scanAll($params);

        return [$cacheKey, ['results' => $results], count($results)];
    }

    /**
     * @param array<int, array<string, mixed>> $results
     * @return array{0: string[], 1: string[]}
     */
    private function extractSymbols(array $results): array
    {
        $symbols = [];
        $tvSymbols = [];
        foreach ($results as $r) {
            $sym = $r['symbol'];
            $symbols[] = $sym;
            $exch = !empty($r['exchange']) ? $r['exchange'] . ':' : '';
            $tvSymbols[] = $exch . $sym;
        }
        return [
            array_values(array_unique($symbols)),
            array_values(array_unique($tvSymbols)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readState(): array
    {
        if (!is_file($this->stateFile)) {
            return ['cursor' => 0];
        }
        $raw = @file_get_contents($this->stateFile);
        if (!is_string($raw) || $raw === '') {
            return ['cursor' => 0];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ['cursor' => 0];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function writeState(array $state): void
    {
        $dir = dirname($this->stateFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->stateFile, json_encode($state, JSON_PRETTY_PRINT), LOCK_EX);
    }
}
