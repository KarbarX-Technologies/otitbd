<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupSchedule;
use App\Support\Backup\BackupSettings;
use App\Support\Backup\DatabaseBackup;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Runs every minute from the scheduler: carries out a "Backup now" from the admin page,
 * else the scheduled backup when its slot is due. Only one backup runs at a time.
 */
#[Signature('otitbd:backup-tick')]
#[Description('Run a requested or scheduled database backup')]
class BackupTick extends Command
{
    /** A run older than this whose process is gone was cut off (reboot, kill). */
    private const STALE_MINUTES = 30;

    public function handle(DatabaseBackup $backups): int
    {
        $now = CarbonImmutable::now();
        $job = null;

        $backups->state()->update(function (array $data) use (&$job, $now): array {
            if ($data['running'] !== null) {
                $running = $data['running'];
                $alive = ! empty($running['pid']) && file_exists('/proc/'.$running['pid']);
                if ($alive || CarbonImmutable::parse($running['started_at'])->greaterThan($now->subMinutes(self::STALE_MINUTES))) {
                    return $data;
                }
                array_unshift($data['history'], $running + ['status' => 'failed', 'message' => 'Stopped before it finished.', 'at' => $now->toIso8601String()]);
                $data['running'] = null;
            }

            if ($data['pending'] !== null) {
                $job = $data['pending'];
                $data['pending'] = null;
            } else {
                $settings = BackupSettings::all();
                $last = $data['last_scheduled_at'] ? CarbonImmutable::parse($data['last_scheduled_at']) : null;
                if ($settings['enabled'] && BackupSchedule::isDue($now, $settings['frequency'], $settings['start_hour'], $last)) {
                    $job = ['by' => 'schedule'];
                    $data['last_scheduled_at'] = $now->toIso8601String();
                }
            }

            if ($job !== null) {
                $data['running'] = $job + ['pid' => getmypid(), 'started_at' => $now->toIso8601String()];
            }

            return $data;
        });

        if ($job === null) {
            return self::SUCCESS;
        }

        $entry = ['by' => $job['by'] ?? null, 'started_at' => $now->toIso8601String()];
        try {
            $result = $backups->backup();
            $entry += [
                'status' => $result['errors'] === [] ? 'ok' : 'warning', 'file' => $result['name'], 'size' => $result['size'],
                'uploaded' => $result['uploaded'], 'message' => implode(' | ', $result['errors']),
            ];
            $this->info('Backup done: '.$result['name']);
        } catch (Throwable $e) {
            report($e);
            $entry += ['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 1000)];
            $this->error($e->getMessage());
        } finally {
            $backups->state()->update(function (array $data) use ($entry): array {
                $data['running'] = null;
                array_unshift($data['history'], $entry + ['at' => now()->toIso8601String()]);

                return $data;
            });
        }

        return $entry['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}
