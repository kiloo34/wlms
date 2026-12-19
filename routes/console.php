<?php

use App\Modules\Identity\Infrastructure\Persistence\Eloquent\Models\UserAccessLogModel;
use Illuminate\Support\Facades\Schedule;

// Scheduled tasks are registered here.

// Pengingat pekerjaan per tipe. Jam kirim & jadwal diatur di Pengaturan > Pengingat;
// dicek tiap 15 menit dan setiap pengingat hanya terkirim sekali.
Schedule::command('workload:send-reminders')->everyFifteenMinutes()->withoutOverlapping();

// Watchdog untuk import yang macet di PENDING/PROCESSING karena worker mati/timeout.
Schedule::command('imports:fail-stale --minutes=30')->everyTenMinutes()->withoutOverlapping();

// Pembersihan rutin failed jobs (7 hari) & retensi user_access_logs (1 tahun).
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('model:prune', ['--model' => [UserAccessLogModel::class]])->daily();
