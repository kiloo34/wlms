# Laravel Cloud Deployment Checklist (WLMS)

Checklist operasional sebelum dan sesudah deploy WLMS ke **Laravel Cloud**.

## 1. Environment Variables

- `APP_ENV=production`, `APP_DEBUG=false`
- **Database**: PostgreSQL managed Laravel Cloud (`DB_CONNECTION=pgsql`)
- **Redis**: Aktifkan Redis untuk cache & queue:
    ```env
    CACHE_STORE=redis
    QUEUE_CONNECTION=redis
    ```
- **Object Storage (S3 / Cloudflare R2)** untuk lampiran & berkas import:
    ```env
    FILESYSTEM_DISK=s3
    ```
- **Managed Reverb (WebSocket)**:
    ```env
    BROADCAST_CONNECTION=reverb
    VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
    VITE_REVERB_HOST="${REVERB_HOST}"
    VITE_REVERB_PORT=443
    VITE_REVERB_SCHEME=https
    ```

## 2. Background Processes (Laravel Cloud Dashboard)

1. **Queue Worker** (wajib aktif untuk import CSV/Excel & broadcast notifikasi):
    ```bash
    php artisan queue:work --tries=3 --timeout=120
    ```
2. **Scheduler** (wajib aktif untuk pengingat pekerjaan, watchdog `imports:fail-stale`, dan pruning `failed_jobs` & `user_access_logs`):
    - Aktifkan toggle **Scheduler** di Laravel Cloud (`php artisan schedule:run` setiap menit).

## 3. Verifikasi Pasca-Deploy

- Cek `/up` mengembalikan HTTP `200`.
- Tes upload import CSV di `/admin/import-workload` dan pastikan status berpindah `PENDING` → `PROCESSING` → `COMPLETED`.
- Cek log warning query lambat (`Slow query detected`, ambang 500ms) di Laravel Cloud Logs.
