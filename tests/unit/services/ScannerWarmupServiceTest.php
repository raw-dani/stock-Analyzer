<?php

declare(strict_types=1);

namespace tests\unit\services;

use app\services\ScannerWarmupService;
use Codeception\Test\Unit;
use Yii;

final class ScannerWarmupServiceTest extends Unit
{
    private string $tmpDir;

    protected function _before(): void
    {
        parent::_before();
        $this->tmpDir = Yii::getAlias('@runtime') . DIRECTORY_SEPARATOR . 'warmup_test_' . uniqid('', true);
        @mkdir($this->tmpDir, 0775, true);
    }

    protected function _after(): void
    {
        @unlink($this->tmpDir . DIRECTORY_SEPARATOR . 'state.json');
        @unlink($this->tmpDir . DIRECTORY_SEPARATOR . 'lock.lock');
        @rmdir($this->tmpDir);
        parent::_after();
    }

    public function testRollingQueueCoversAllStrategiesAndPrioritizesDaily(): void
    {
        $svc = new ScannerWarmupService(
            $this->tmpDir . DIRECTORY_SEPARATOR . 'state.json',
            $this->tmpDir . DIRECTORY_SEPARATOR . 'lock.lock'
        );

        $queue = $svc->getRollingQueue();
        $this->assertCount(50, $queue); // 11 stock * 4 TF + 2 crypto * 3 TF

        // First 11 slots must all be TF 24 (1D)
        for ($i = 0; $i < 11; $i++) {
            $this->assertSame(24, $queue[$i]['timeframe']);
        }

        // Every supported strategy must appear in queue
        $present = array_unique(array_column($queue, 'strategy'));
        foreach (ScannerWarmupService::getSupportedStrategies() as $strategy) {
            $this->assertContains($strategy, $present);
        }
    }

    public function testBuildSlotCacheKeyWorksForEveryQueueSlot(): void
    {
        $svc = new ScannerWarmupService(
            $this->tmpDir . DIRECTORY_SEPARATOR . 'state.json',
            $this->tmpDir . DIRECTORY_SEPARATOR . 'lock.lock'
        );

        foreach ($svc->getRollingQueue() as $slot) {
            $key = $svc->buildSlotCacheKey($slot);
            $this->assertNotEmpty($key);
        }
    }

    public function testRunNextSkipsCachedSlotsAndRespectsLock(): void
    {
        $stateFile = $this->tmpDir . DIRECTORY_SEPARATOR . 'state.json';
        $lockFile  = $this->tmpDir . DIRECTORY_SEPARATOR . 'lock.lock';
        $svc = new ScannerWarmupService($stateFile, $lockFile);

        // Pre-populate cache for all slots using dummy payloads to test fast skip & all_cached
        $cache = Yii::$app->cache;
        $this->assertNotNull($cache);

        $backup = [];
        foreach ($svc->getRollingQueue() as $slot) {
            $key = $svc->buildSlotCacheKey($slot);
            $backup[$key] = $cache->get($key);
            $cache->set($key, ['dummy' => true], 60);
        }

        try {
            $res = $svc->runNext(false);
            $this->assertSame('all_cached', $res['status']);
            $this->assertSame(50, $res['skipped_hits']);
            $this->assertFileExists($stateFile);

            // Simulate active lock held by another worker
            $fh = fopen($lockFile, 'c+');
            $this->assertNotFalse($fh);
            $this->assertTrue(flock($fh, LOCK_EX | LOCK_NB));
            $lockedRes = $svc->runNext(false);
            $this->assertSame('skipped_locked', $lockedRes['status']);
            flock($fh, LOCK_UN);
            fclose($fh);
        } finally {
            foreach ($backup as $key => $val) {
                if ($val === false) {
                    $cache->delete($key);
                } else {
                    $cache->set($key, $val, 86400);
                }
            }
        }
    }
}
