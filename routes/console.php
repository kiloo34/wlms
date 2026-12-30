<?php

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserAccessLogModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Scheduled tasks are registered here.

// Pengingat pekerjaan per tipe. Jam kirim & jadwal diatur di Pengaturan > Pengingat;
// dicek pukul 08:00, 13:00, dan 18:00 WIB setiap hari, dan setiap pengingat hanya terkirim sekali.
Schedule::command('workload:send-reminders')
    ->cron('0 8,13,18 * * *')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(10);

// Watchdog import macet: jalan tiap 30 menit hanya jika ada penanda import baru di cache,
// ditambah 1x/hari sebagai jaring pengaman bila cache sempat di-flush/restart.
Schedule::command('imports:fail-stale --minutes=30')
    ->everyThirtyMinutes()
    ->when(fn (): bool => Cache::has('imports:recent'))
    ->withoutOverlapping(10);
Schedule::command('imports:fail-stale --minutes=30')->daily()->withoutOverlapping(10);

// Pembersihan rutin failed jobs (7 hari) & retensi user_access_logs (1 tahun).
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('model:prune', ['--model' => [UserAccessLogModel::class]])->daily();
