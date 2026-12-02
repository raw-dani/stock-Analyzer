<?php

declare(strict_types=1);

namespace app\commands;

use app\services\ScannerWarmupService;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\helpers\Console;

/**
 * Rolling Cache Pre-Warming untuk seluruh strategi scanner agar halaman web tidak timeout.
 *
 * Contoh cron (tiap 2 menit, 1 slot per eksekusi):
 *   *\/2 * * * * php /path/to/yii warmup/rolling >> /path/to/runtime/logs/warmup.log 2>&1
 *
 * Contoh setelah sync data:
 *   php yii warmup/batch --count=11
 */
final class WarmupController extends Controller
{
    public bool $force = false;
    public int $count = 1;
    public ?string $timeframe = null;
    public bool $useLearned = false;
    public float $maxLoad = 0.0;
    public int $sleepMs = 150;

    public function beforeAction($action): bool
    {
        ScannerWarmupService::applyLowCpuPriority();
        return parent::beforeAction($action);
    }

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), match ($actionID) {
            'rolling'  => ['force', 'maxLoad'],
            'batch'    => ['count', 'force', 'maxLoad', 'sleepMs'],
            'strategy' => ['timeframe', 'useLearned', 'force'],
            'all'      => ['force', 'sleepMs'],
            default    => [],
        });
    }

    /**
     * Jalankan 1 slot strategi x timeframe berikutnya secara rolling.
     */
    public function actionRolling(): int
    {
        $service = new ScannerWarmupService();
        $res = $service->runNext($this->force, ['maxLoad' => $this->maxLoad]);

        $status = $res['status'] ?? 'unknown';
        if ($status === 'skipped_locked') {
            $this->stdout("[SKIP] {$res['message']}\n", Console::FG_YELLOW);
            return ExitCode::OK;
        }
        if ($status === 'skipped_high_load') {
            $this->stdout("[SKIP_LOAD] {$res['message']}\n", Console::FG_YELLOW);
            return ExitCode::OK;
        }
        if ($status === 'all_cached') {
            $this->stdout(sprintf(
                "[OK] Seluruh %d slot sudah ter-cache (all_cached, next_cursor=%d).\n",
                $res['total_slots'] ?? 0,
                $res['next_cursor'] ?? 0
            ), Console::FG_GREEN);
            return ExitCode::OK;
        }
        if ($status === 'error') {
            $this->stderr(sprintf(
                "[ERROR] %s (tf=%s): %s\n",
                $res['strategy'] ?? '-',
                (string) ($res['timeframe'] ?? '-'),
                $res['error'] ?? ($res['message'] ?? 'Unknown error')
            ), Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout(sprintf(
            "[%s] slot %d/%d: %s | tf=%s | items=%s | %.1f ms (skipped_hits=%d, next=%d)\n",
            strtoupper($status),
            ((int) ($res['slot_index'] ?? 0)) + 1,
            (int) ($res['total_slots'] ?? 0),
            $res['strategy'] ?? '-',
            (string) ($res['timeframe'] ?? '-'),
            $res['count'] !== null ? (string) $res['count'] : '-',
            (float) ($res['elapsed_ms'] ?? 0),
            (int) ($res['skipped_hits'] ?? 0),
            (int) ($res['next_cursor'] ?? 0)
        ), Console::FG_GREEN);

        return ExitCode::OK;
    }

    /**
     * Jalankan N slot rolling berurutan (misal --count=5 setelah sync data).
     */
    public function actionBatch(): int
    {
        $service = new ScannerWarmupService();
        $count = max(1, $this->count);
        $sleepUs = max(0, $this->sleepMs) * 1000;
        $warmed = 0;

        for ($i = 0; $i < $count; $i++) {
            $res = $service->runNext($this->force, ['maxLoad' => $this->maxLoad]);
            $status = $res['status'] ?? 'unknown';

            if ($status === 'skipped_locked') {
                $this->stdout("[SKIP] {$res['message']}\n", Console::FG_YELLOW);
                break;
            }
            if ($status === 'skipped_high_load') {
                $this->stdout("[SKIP_LOAD] {$res['message']}\n", Console::FG_YELLOW);
                break;
            }
            if ($status === 'all_cached') {
                $this->stdout("[OK] Seluruh slot sudah ter-cache.\n", Console::FG_GREEN);
                break;
            }
            if ($status === 'error') {
                $this->stderr(sprintf(
                    "[ERROR] %s (tf=%s): %s\n",
                    $res['strategy'] ?? '-',
                    (string) ($res['timeframe'] ?? '-'),
                    $res['error'] ?? ($res['message'] ?? 'Unknown error')
                ), Console::FG_RED);
                continue;
            }

            $warmed++;
            $this->stdout(sprintf(
                "[%d/%d] %s (tf=%s) -> %d items (%.1f ms)\n",
                $i + 1,
                $count,
                $res['strategy'] ?? '-',
                (string) ($res['timeframe'] ?? '-'),
                (int) ($res['count'] ?? 0),
                (float) ($res['elapsed_ms'] ?? 0)
            ), Console::FG_GREEN);

            if ($sleepUs > 0 && ($i + 1) < $count) {
                usleep($sleepUs);
            }
        }

        $this->stdout("Batch selesai: {$warmed} slot dipanaskan.\n", Console::FG_CYAN);
        return ExitCode::OK;
    }

    /**
     * Warmup strategi spesifik (semua timeframe atau --timeframe=24).
     */
    public function actionStrategy(string $strategy): int
    {
        if (!in_array($strategy, ScannerWarmupService::getSupportedStrategies(), true)) {
            $this->stderr("Strategi tidak dikenal: {$strategy}\n", Console::FG_RED);
            $this->stdout('Daftar strategi: ' . implode(', ', ScannerWarmupService::getSupportedStrategies()) . "\n");
            return ExitCode::USAGE;
        }

        $tf = $this->timeframe;
        if ($tf !== null && ctype_digit($tf)) {
            $tf = (int) $tf;
        }

        $service = new ScannerWarmupService();
        $results = $service->runStrategy($strategy, $tf, $this->useLearned, $this->force);

        foreach ($results as $r) {
            if (($r['status'] ?? '') === 'error') {
                $this->stderr(sprintf("[ERROR] %s tf=%s: %s\n", $r['strategy'], (string) $r['timeframe'], $r['error'] ?? ''), Console::FG_RED);
            } else {
                $this->stdout(sprintf(
                    "[%s] %s | tf=%s | items=%s | %.1f ms\n",
                    strtoupper((string) $r['status']),
                    $r['strategy'],
                    (string) $r['timeframe'],
                    $r['count'] !== null ? (string) $r['count'] : '-',
                    (float) ($r['elapsed_ms'] ?? 0)
                ), Console::FG_GREEN);
            }
        }

        return ExitCode::OK;
    }

    /**
     * Warmup seluruh antrean strategi & timeframe secara berurutan.
     */
    public function actionAll(): int
    {
        $service = new ScannerWarmupService();
        $queue = $service->getRollingQueue();
        $total = count($queue);
        $sleepUs = max(0, $this->sleepMs) * 1000;

        $this->stdout("Memulai warmup penuh ({$total} slot)...\n", Console::FG_CYAN);
        foreach ($queue as $idx => $slot) {
            $r = $service->warmSlot($slot, $this->force, ['gc' => true]);
            $prefix = sprintf('[%d/%d]', $idx + 1, $total);
            if (($r['status'] ?? '') === 'error') {
                $this->stderr("{$prefix} ERROR {$r['strategy']} tf={$r['timeframe']}: {$r['error']}\n", Console::FG_RED);
            } else {
                $this->stdout(sprintf(
                    "%s %s %s tf=%s (items=%s, %.1f ms)\n",
                    $prefix,
                    strtoupper((string) $r['status']),
                    $r['strategy'],
                    (string) $r['timeframe'],
                    $r['count'] !== null ? (string) $r['count'] : '-',
                    (float) ($r['elapsed_ms'] ?? 0)
                ), Console::FG_GREEN);
            }
            if ($sleepUs > 0 && ($r['status'] ?? '') === 'warmed' && ($idx + 1) < $total) {
                usleep($sleepUs);
            }
        }

        return ExitCode::OK;
    }

    /**
     * Tampilkan status cache HIT/MISS seluruh antrean rolling.
     */
    public function actionStatus(): int
    {
        $service = new ScannerWarmupService();
        $status = $service->getStatus();
        $state = $status['state'] ?? [];

        $this->stdout(sprintf(
            "Warmup Status: %d/%d HIT, %d MISS | cursor=%d\n",
            $status['cached'],
            $status['total'],
            $status['missed'],
            (int) ($state['cursor'] ?? 0)
        ), Console::FG_CYAN);

        if (!empty($state['last_run_at'])) {
            $slot = $state['last_slot'] ?? [];
            $this->stdout(sprintf(
                "Last run: %s (%s tf=%s, status=%s, %.1f ms)\n\n",
                date('Y-m-d H:i:s', (int) $state['last_run_at']),
                $slot['strategy'] ?? '-',
                (string) ($slot['timeframe'] ?? '-'),
                $state['last_status'] ?? '-',
                (float) ($state['last_elapsed_ms'] ?? 0)
            ));
        }

        foreach ($status['items'] as $item) {
            $tag = $item['cached'] ? 'HIT ' : 'MISS';
            $color = $item['cached'] ? Console::FG_GREEN : Console::FG_YELLOW;
            $this->stdout(sprintf(
                "  [%2d] [%s] %-18s tf=%-4s\n",
                $item['index'] + 1,
                $tag,
                $item['strategy'],
                (string) $item['timeframe']
            ), $color);
        }

        return ExitCode::OK;
    }
}
