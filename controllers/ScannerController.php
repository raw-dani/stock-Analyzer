<?php

declare(strict_types=1);

namespace app\controllers;

use app\models\AccBacktestTrial;
use app\models\form\ScanFilterForm;
use app\models\Stock;
use app\services\AccLearningService;
use app\services\AccumulationBacktestService;
use app\services\BacktestMetricsHelper;
use app\services\MarketDataService;
use app\services\ScannerService;
use app\services\SignalEngineService;
use app\services\VolumeAnalyzerService;
use Yii;
use yii\web\Controller;

/**
 * Stock scanner — filter + GridView (task 6.3).
 */
final class ScannerController extends Controller
{
    public function actionIndex(): string
    {
        $form = new ScanFilterForm();

        $query = Yii::$app->request->get();
        $query = array_filter($query, fn ($v) => $v !== '' && $v !== null);
        $form->load($query, '');

        $dataProvider = Yii::$container->get(ScannerService::class)->search($form);

        $stats = [
            'total' => $dataProvider->getTotalCount(),
            'strongBuy' => 0,
            'heavyAccumulation' => 0,
            'avgRvol' => 0.0,
        ];

        $symbols = [];
        $tvSymbols = [];

        try {
            $baseQuery = clone $dataProvider->query;
            if ($form->mode === 'daily') {
                $statDaily = (clone $baseQuery)->asArray()->all();
                $strongBuy = 0;
                $sumBuyRatio = 0.0;
                $validCount = 0;
                foreach ($statDaily as $row) {
                    $b = (float) ($row['buy_volume'] ?? 0);
                    $s = (float) ($row['sell_volume'] ?? 0);
                    $tot = $b + $s;
                    if ($tot > 0) {
                        $ratio = $b / $tot;
                        if ($ratio >= 0.70) {
                            $strongBuy++;
                        }
                        $sumBuyRatio += $ratio;
                        $validCount++;
                    }
                }
                $stats['strongBuy'] = $strongBuy;
                $stats['heavyAccumulation'] = $strongBuy;
                $stats['avgRvol'] = $validCount > 0 ? round(($sumBuyRatio / $validCount) * 100, 1) : 0.0;
            } else {
                $statRow = (clone $baseQuery)
                    ->select([
                        'strongBuy' => new \yii\db\Expression("SUM(CASE WHEN {{%weekly_analysis}}.signal = 'STRONG_BUY' THEN 1 ELSE 0 END)"),
                        'heavyAccumulation' => new \yii\db\Expression('SUM(CASE WHEN {{%weekly_analysis}}.buy_ratio >= 0.70 THEN 1 ELSE 0 END)'),
                        'avgRvol' => new \yii\db\Expression('AVG({{%weekly_analysis}}.rvol)'),
                    ])
                    ->asArray()
                    ->one();

                $stats['strongBuy'] = (int) ($statRow['strongBuy'] ?? 0);
                $stats['heavyAccumulation'] = (int) ($statRow['heavyAccumulation'] ?? 0);
                $stats['avgRvol'] = round((float) ($statRow['avgRvol'] ?? 0), 2);
            }

            // Extract unique symbols for 1-click clipboard copy / TradingView watchlist (dibatasi 500 teratas agar ringan)
            $rows = (clone $baseQuery)->select(['{{%stock}}.symbol', '{{%stock}}.exchange'])->limit(500)->asArray()->all();
            foreach ($rows as $r) {
                if (!empty($r['symbol'])) {
                    $sym = (string) $r['symbol'];
                    $symbols[] = $sym;
                    $exch = !empty($r['exchange']) ? $r['exchange'] . ':' : '';
                    $tvSymbols[] = $exch . $sym;
                }
            }
            $symbols = array_values(array_unique($symbols));
            $tvSymbols = array_values(array_unique($tvSymbols));
        } catch (\Throwable $e) {
            Yii::warning('Scanner stats error: ' . $e->getMessage(), 'app\services\scanner');
        }

        return $this->render('index', [
            'searchModel' => $form,
            'dataProvider' => $dataProvider,
            'stats' => $stats,
            'symbols' => $symbols,
            'tvSymbols' => $tvSymbols,
        ]);
    }

    /**
     * Export hasil filter scanner ke CSV.
     */
    public function actionExport(): \yii\web\Response
    {
        $form = new ScanFilterForm();
        $query = Yii::$app->request->get();
        $query = array_filter($query, fn ($v) => $v !== '' && $v !== null);
        $form->load($query, '');
        $form->limit = 5000;

        $dataProvider = Yii::$container->get(ScannerService::class)->search($form);
        $dataProvider->pagination = false;

        $models = $dataProvider->getModels();
        $isDaily = $form->mode === 'daily';
        $filename = 'stock_scanner_' . ($isDaily ? 'daily' : 'weekly') . '_' . date('Ymd_His') . '.csv';

        $handle = fopen('php://temp', 'r+');
        if ($isDaily) {
            fputcsv($handle, ['Tanggal', 'Simbol', 'Nama Perusahaan', 'Bursa', 'Sektor', 'Harga Close', 'Volume', 'Buy Volume', 'Sell Volume', 'Buy Ratio %']);
            foreach ($models as $m) {
                $total = (int) $m->buy_volume + (int) $m->sell_volume;
                $ratioPct = $total > 0 ? round(($m->buy_volume / $total) * 100, 2) : 0;
                fputcsv($handle, [
                    $m->date,
                    $m->stock->symbol ?? '',
                    $m->stock->name ?? '',
                    $m->stock->exchange ?? '',
                    $m->stock->sector ?? '',
                    $m->close,
                    $m->volume,
                    $m->buy_volume,
                    $m->sell_volume,
                    $ratioPct,
                ]);
            }
        } else {
            fputcsv($handle, ['Tanggal Minggu', 'Simbol', 'Nama Perusahaan', 'Bursa', 'Sektor', 'Harga', 'Market Cap', 'Buy Ratio %', 'RVOL', 'Vol Growth %', 'Skor', 'Sinyal']);
            foreach ($models as $m) {
                fputcsv($handle, [
                    $m->week_start,
                    $m->stock->symbol ?? '',
                    $m->stock->name ?? '',
                    $m->stock->exchange ?? '',
                    $m->stock->sector ?? '',
                    $m->close_price,
                    $m->stock->market_cap ?? '',
                    $m->buy_ratio !== null ? round($m->buy_ratio * 100, 2) : '',
                    $m->rvol,
                    $m->volume_growth !== null ? round($m->volume_growth * 100, 2) : '',
                    $m->score,
                    $m->signal,
                ]);
            }
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return Yii::$app->response->sendContentAsFile($content, $filename, [
            'mimeType' => 'text/csv',
            'inline' => false,
        ]);
    }

    public function actionRunScan(): \yii\web\Response
    {
        // Hindari timeout PHP script pada web server
        @ini_set('max_execution_time', '300');
        @set_time_limit(300);

        $form = new ScanFilterForm();

        $query = Yii::$app->request->get();
        $query = array_filter($query, fn ($v) => $v !== '' && $v !== null);
        $form->load($query, '');

        $dbOk = false;
        try {
            Yii::$app->getDb()->createCommand('SELECT 1')->queryScalar();
            $dbOk = true;
        } catch (\Throwable $e) {
            Yii::error('DB connection failed: ' . $e->getMessage(), 'app\services\scanner');
        }

        if (!$dbOk) {
            Yii::$app->session->setFlash('danger', 'Gagal terhubung ke database. Scan dibatalkan.');
            return $this->redirect(['index', 'exchange' => $form->exchange, 'sector' => $form->sector, 'symbol' => $form->symbol, 'minScore' => $form->minScore, 'minBuyRatio' => $form->minBuyRatio, 'minMarketCap' => $form->minMarketCap, 'maxMarketCap' => $form->maxMarketCap, 'minPrice' => $form->minPrice, 'maxPrice' => $form->maxPrice, 'minVolume' => $form->minVolume, 'signal' => $form->signal, 'mode' => $form->mode]);
        }

        $stockQuery = Stock::find()->where(['active' => true]);

        if ($form->exchange !== null && $form->exchange !== '') {
            $stockQuery->andWhere(['exchange' => $form->exchange]);
        }
        if ($form->sector !== null && $form->sector !== '') {
            $stockQuery->andWhere(['sector' => $form->sector]);
        }
        if ($form->symbol !== null && $form->symbol !== '') {
            $stockQuery->andWhere(['like', 'symbol', $form->symbol]);
        }

        $stocks = $stockQuery->all();
        $stockCount = count($stocks);
        $filterLabel = $form->exchange ?: 'all exchange';

        Yii::info('Berhasil terhubung ke database.', 'app\services\scanner');
        Yii::info("Mencoba koneksi data provider: " . (string) (Yii::$app->params['marketDataProvider'] ?? 'csv'), 'app\services\scanner');
        Yii::info("Scan dimulai: {$stockCount} saham (filter: {$filterLabel}, mode: {$form->mode})", 'app\services\scanner');

        // 1. Pastikan seluruh bar candle harian memiliki klasifikasi buy/sell volume
        // Operasi SQL batch ini instan (< 0.1 detik) bahkan untuk ratusan ribu record
        try {
            Yii::$app->db->createCommand("
                UPDATE {{%daily_price}} 
                SET buy_volume = CASE 
                    WHEN close > open THEN volume 
                    WHEN close < open THEN 0 
                    ELSE FLOOR(volume / 2) 
                END,
                sell_volume = CASE 
                    WHEN close > open THEN 0 
                    WHEN close < open THEN volume 
                    ELSE (volume - FLOOR(volume / 2)) 
                END
                WHERE buy_volume IS NULL
            ")->execute();
        } catch (\Throwable $e) {
            Yii::warning('Batch update buy/sell volume error: ' . $e->getMessage(), 'app\services\scanner');
        }

        $hasSpecificSymbol = !empty($form->symbol);

        if ($hasSpecificSymbol) {
            $marketService = new MarketDataService(Yii::$app->get('marketData')->get());
            $analyzer = new VolumeAnalyzerService();
            $engine = new SignalEngineService();
            $fromDate = date('Y-m-d', strtotime('-60 days'));

            foreach ($stocks as $stock) {
                try {
                    $marketService->syncSymbol($stock->symbol, $fromDate);
                    $analyzer->analyzeStock($stock->id);
                    $engine->scoreStock($stock);
                } catch (\Throwable $e) {
                    Yii::warning("Sync gagal {$stock->symbol}: " . $e->getMessage(), 'app\services\scanner');
                }
            }
            $flashMsg = "Sinkronisasi & scoring simbol {$form->symbol} berhasil diperbarui.";
        } elseif ($form->mode === 'daily') {
            // MODE DAILY:
            // Data harian dibaca langsung dari tabel daily_price (sudah ter-update via batch SQL di atas).
            // Tidak perlu melakukan loop aggregateWeekly() & scoreStock() untuk 393 saham yang memicu HTTP Timeout.
            $flashMsg = "Scan Harian berhasil diperbarui! Menampilkan hasil volume harian terbaru untuk {$stockCount} saham ({$filterLabel}).";
        } else {
            // MODE WEEKLY (atau default):
            $analyzer = new VolumeAnalyzerService();
            $engine = new SignalEngineService();

            $analyzedCount = 0;
            foreach ($stocks as $stock) {
                try {
                    $analyzer->aggregateWeekly($stock->id);
                    $engine->scoreStock($stock);
                    $analyzedCount++;
                } catch (\Throwable $e) {
                    // ignore individual failure
                }
            }

            $flashMsg = "Scan selesai! Analisis & scoring mingguan berhasil diperbarui untuk {$analyzedCount} saham ({$filterLabel}).";
        }

        // Invalidate scan cache agar hasil scan terbaru langsung terlihat
        \app\services\ScannerCacheService::invalidateVersions();
        if (Yii::$app->cache !== null) {
            Yii::$app->cache->flush();
        }

        Yii::$app->session->setFlash('success', $flashMsg);

        $redirectParams = array_filter([
            'exchange' => $form->exchange,
            'sector' => $form->sector,
            'symbol' => $form->symbol,
            'minScore' => $form->minScore,
            'minBuyRatio' => $form->minBuyRatio,
            'minMarketCap' => $form->minMarketCap,
            'maxMarketCap' => $form->maxMarketCap,
            'minPrice' => $form->minPrice,
            'maxPrice' => $form->maxPrice,
            'minVolume' => $form->minVolume,
            'signal' => $form->signal,
            'mode' => $form->mode,
            'pattern' => $form->pattern,
            'marketBoard' => $form->marketBoard,
        ], fn ($v) => $v !== null && $v !== '');

        return $this->redirect(array_merge(['index'], $redirectParams));
    }

    /**
     * Halaman Validasi & Backtesting Akumulasi:
     * Menguji kombinasi parameter RVOL, CMF, Persistence, Net Buy, OBV Slope, Window.
     */
    public function actionBacktest(): string
    {
        $request = Yii::$app->request;
        $symbol = trim((string) $request->get('symbol', ''));
        $exchange = trim((string) $request->get('exchange', ''));
        $rvol = (float) $request->get('rvol', 2.0);
        $cmf = (float) $request->get('cmf', 0.10);
        $persistence = (int) $request->get('persistence', 3);
        $netBuyDays = (int) $request->get('netBuyDays', 5);
        $obvSlope = (int) $request->get('obvSlope', 10);
        $accWindow = (int) $request->get('accWindow', 10);
        $feePct = (float) $request->get('feePct', 0.30);
        $slippagePct = (float) $request->get('slippagePct', 0.10);
        $splitRatio = (float) $request->get('splitRatio', 0.70);
        $maxStocks = (int) $request->get('maxStocks', 30);

        $backtestService = new AccumulationBacktestService();

        // 1. Jalankan pengujian parameter saat ini dengan walk-forward
        $singleResult = $backtestService->runBacktest([
            'symbol' => $symbol ?: null,
            'exchange' => $exchange ?: null,
            'rvolThreshold' => $rvol,
            'cmfThreshold' => $cmf,
            'persistenceDays' => $persistence,
            'netBuyLookback' => $netBuyDays,
            'obvSlopePeriod' => $obvSlope,
            'accWindow' => $accWindow,
            'feePct' => $feePct,
            'slippagePct' => $slippagePct,
            'splitRatio' => $splitRatio,
            'maxStocks' => $maxStocks,
        ]);

        // 2. Jalankan perbandingan multi-preset untuk benchmarking
        $comparisonResults = $backtestService->runParameterComparison([
            'symbol' => $symbol ?: null,
            'exchange' => $exchange ?: null,
            'feePct' => $feePct,
            'slippagePct' => $slippagePct,
            'splitRatio' => $splitRatio,
            'maxStocks' => min(20, $maxStocks),
        ]);

        return $this->render('backtest', [
            'singleResult' => $singleResult,
            'comparisonResults' => $comparisonResults,
            'params' => [
                'symbol' => $symbol,
                'exchange' => $exchange,
                'rvol' => $rvol,
                'cmf' => $cmf,
                'persistence' => $persistence,
                'netBuyDays' => $netBuyDays,
                'obvSlope' => $obvSlope,
                'accWindow' => $accWindow,
                'feePct' => $feePct,
                'slippagePct' => $slippagePct,
                'splitRatio' => $splitRatio,
                'maxStocks' => $maxStocks,
            ],
        ]);
    }

    /**
     * Scanner sinyal jual terpadu - agregasi dari seluruh 10 strategi.
     */
    public function actionSellSignals(): string
    {
        @ini_set('memory_limit', '512M');
        @ini_set('max_execution_time', '300');
        @set_time_limit(300);

        $timeframe = (int) Yii::$app->request->get('timeframe', 24);
        $minSellCount = (int) Yii::$app->request->get('min_sell', 1);

        // Smart Version Caching untuk scanner sinyal jual
        $cache = Yii::$app->cache;
        $dataVersion = \app\services\ScannerCacheService::getDataVersion($timeframe);
        $cacheKey = 'sell_signals_' . md5(json_encode([
            'ver' => $dataVersion,
            'tf' => $timeframe,
            'min' => $minSellCount,
        ]));

        if ($cache && !Yii::$app->request->get('nocache')) {
            $cached = $cache->get($cacheKey);
            if (is_array($cached)) {
                return $this->render('sell-signals', [
                    'results'      => $cached['results'],
                    'timeframe'    => $timeframe,
                    'minSellCount' => $minSellCount,
                    'totalScanned' => $cached['totalScanned'],
                    'fromCache'    => true,
                ]);
            }
        }

        $stocks = Stock::find()->where(['active' => true])->orderBy('symbol')->all();

        $synthesisService = new \app\services\StockStrategySynthesisService();
        $results = [];

        foreach ($stocks as $stock) {
            try {
                $eval = $synthesisService->evaluateStock($stock, 'all', ['timeframe' => $timeframe]);
                $exitSignals = $eval['exit_signals'] ?? ['active_sell_count' => 0, 'signals' => [], 'recommendation' => '', 'badge' => 'success'];
                $sellCount = (int) ($exitSignals['active_sell_count'] ?? 0);

                if ($sellCount < $minSellCount) {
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
                // Lewati saham yang bermasalah pada kalkulasi
                continue;
            }
        }

        // Urutkan saham berdasarkan jumlah sinyal jual terbanyak
        usort($results, fn($a, $b) => $b['sell_count'] <=> $a['sell_count']);

        $totalScanned = count($stocks);

        if ($cache) {
            $cache->set($cacheKey, [
                'results' => $results,
                'totalScanned' => $totalScanned,
            ], \app\services\ScannerCacheService::DEFAULT_TTL);
        }

        return $this->render('sell-signals', [
            'results'      => $results,
            'timeframe'    => $timeframe,
            'minSellCount' => $minSellCount,
            'totalScanned' => $totalScanned,
            'fromCache'    => false,
        ]);
    }
}
