# Laravel Platform Adoption Plan

Rencana adopsi fitur Laravel 13, Inertia v3, dan ekosistem first-party yang belum dipakai di WLMS, diurutkan berdasarkan prioritas ROI dan trigger YAGNI agar dieksekusi bertahap per branch & PR.

---

## Gelombang 1 — Quick Wins (Prioritas Tinggi, 0 Dependency Baru)

### LP-01: Aktifkan Laravel Nightwatch (Selesai)

- **Status / Lokasi:** Paket `laravel/nightwatch` sudah terpasang di [`composer.json`](../composer.json#L17), belum terkonfigurasi di `.env.example` dan environment produksi.
- **Cakupan:** Lengkapi variabel konfigurasi Nightwatch di `.env.example` serta environment server (prasyarat langsung untuk `TD-05` dan `TD-09`).
- **Branch usulan:** `chore/nightwatch-setup`
- **Trigger:** Sebelum go-live penuh agar slow query, exception runtime, dan performa queue terukur.

### LP-02: `Context` Facade untuk Tracing Log & Queue (Selesai)

- **Lokasi target:** Middleware HTTP (misalnya setelah autentikasi/resolusi workspace) dan job antrean.
- **Cakupan:** Sisipkan `Context::add(['request_id', 'user_id', 'workspace_id'])` secara otomatis agar seluruh log aplikasi dan queued job membawa jejak konteks yang konsisten.
- **Branch usulan:** `feat/request-context-tracing`
- **Trigger:** Dibutuhkan untuk korelasi investigasi audit log dan error per request lintas HTTP & worker.

### LP-03: `Model::shouldBeStrict()` Penuh di Non-Prod (Selesai)

- **Lokasi target:** [`AppServiceProvider.php:L36`](../app/Providers/AppServiceProvider.php#L36)
- **Cakupan:** Tingkatkan `Model::preventLazyLoading(! app()->isProduction())` menjadi `Model::shouldBeStrict(! app()->isProduction())` (mengaktifkan `preventSilentlyDiscardingAttributes()` dan `preventAccessingMissingAttributes()`), lalu verifikasi seluruh test suite.
- **Branch usulan:** `chore/eloquent-strict-mode`
- **Trigger:** Dapat dikerjakan kapan saja di fase hardening untuk mencegah bug silent typo atribut Eloquent.

---

## Gelombang 2 — Performa & Keandalan (Core Laravel + Inertia v3)

### LP-04: Inertia v3 Deferred Props (`Inertia::defer`, `Inertia::merge`) (Selesai)

- **Lokasi target:** Controller halaman berat seperti Dashboard, Laporan Project, dan Audit Logs.
- **Cakupan:** Pindahkan widget sekunder yang lambat ke `Inertia::defer()` (serta `Inertia::merge()` untuk infinite/incremental load) agar shell halaman tampil instan tanpa manual `fetch`.
- **Branch usulan:** `perf/inertia-deferred-props`
- **Trigger:** TTFB awal halaman Dashboard atau Laporan dirasa lambat atau setelah metrik Nightwatch menandai endpoint render lama.

### LP-05: `Cache::flexible()` (Stale-While-Revalidate) (Selesai)

- **Lokasi target:** [`HandleInertiaRequests.php:L66`](../app/Shared/Presentation/Http/Middleware/HandleInertiaRequests.php#L66) dan kandidat cache dashboard (`TD-05`).
- **Cakupan:** Ganti `Cache::remember()` pada cache authz dan ringkasan dashboard dengan `Cache::flexible()` agar pengguna tetap mendapat data cepat tanpa lonjakan latency saat cache kedaluwarsa.
- **Branch usulan:** `perf/cache-flexible`
- **Trigger:** Saat invalidasi/expiry cache authz atau dashboard memicu spike query pada jam sibuk.

### LP-06: Queue Hardening (`ShouldBeUnique`, `WithoutOverlapping`, `Bus::batch`) (Selesai)

- **Lokasi target:** [`ImportProjectsJob.php:L21`](../app/Modules/Workload/Application/Jobs/ImportProjectsJob.php#L21) dan [`ImportIssuesJob.php:L21`](../app/Modules/Workload/Application/Jobs/ImportIssuesJob.php#L21)
- **Cakupan:** Tambahkan kontrak `ShouldBeUnique` / middleware `WithoutOverlapping` untuk mencegah job impor duplikat, serta pertimbangkan `Bus::batch()` bila impor besar perlu dipecah per chunk dengan pelacakan progres.
- **Branch usulan:** `feat/import-queue-hardening`
- **Trigger:** Terjadi impor berulang bersamaan atau file impor besar sering mendekati timeout worker.

### LP-07: Atomic Locks (`Cache::lock`) (Selesai)

- **Lokasi target:** Aksi kritis yang rentan race condition (impor serentak, alokasi nomor/slot paralel, penjadwalan).
- **Cakupan:** Bungkus bagian kritis dengan `Cache::lock(...)->block(...)` agar eksekusi paralel aman dari double-submit atau duplikasi state.
- **Branch usulan:** `feat/atomic-locks`
- **Trigger:** Saat uji beban/konkurensi menunjukkan race condition pada operasi tulis paralel.

### LP-08: Signed URLs (`Storage::temporaryUrl` / `URL::temporarySignedRoute`) (Selesai)

- **Lokasi target:** Unduhan lampiran S3/R2 (`ChatController::downloadAttachment`) dan hasil ekspor privat.
- **Cakupan:** Unduhan lampiran chat di disk non-`local` (S3/R2) diarahkan ke `Storage::temporaryUrl()`; lampiran issue di `AttachmentController` masih memakai disk `'local'` (`shortcut:` menunggu migrasi disk S3/R2).
- **Branch usulan:** `perf/signed-storage-urls`
- **Trigger:** Ukuran/frekuensi unduhan lampiran di object storage produksi meningkat dan menyita memory/worker PHP.

### LP-09: Retensi Seragam via `MassPrunable` (`model:prune`) (Selesai)

- **Lokasi target:** [`routes/console.php:L16`](../routes/console.php#L16) dan model log retensi (`user_access_logs`, audit/import log).
- **Cakupan:** Ganti custom command pembersihan manual (`access-logs:prune`) dengan trait `MassPrunable` dan jadwal standar `Schedule::command('model:prune')->daily()`.
- **Branch usulan:** `refactor/model-prunable`
- **Trigger:** Ketika menambah tabel log baru yang membutuhkan kebijakan retensi terpusat.

### LP-10: `defer()` & `Concurrency::run()` (Selesai sebagian — `defer()` via `Cache::flexible()`; `Concurrency::run()` sengaja tidak dipakai di query DB)

- **Lokasi target:** Endpoint dengan kerja sampingan ringan pasca-response atau query analitik/laporan berat yang independen.
- **Cakupan:** `defer()` berjalan melalui `Cache::flexible()` untuk stale-while-revalidate; `Concurrency::run()` sengaja tidak dipaksakan pada query DB karena driver proses memutus koneksi/transaksi DB serta test SQLite `:memory:`.
- **Branch usulan:** `perf/concurrency-and-defer`
- **Trigger:** Ada aksi ringan yang memperlambat response HTTP atau laporan multi-query lambat yang aman diparalelkan.

---

## Gelombang 3 — Ekosistem First-Party (Bersyarat / YAGNI)

Pasang hanya ketika skala atau kebutuhan operasional memenuhi trigger berikut:

### LP-11: Laravel Scout (Meilisearch / Typesense)

- **Branch usulan:** `feat/scout-search`
- **Trigger:** Jumlah issue per proyek melewati **5.000** atau dibutuhkan full-text & fuzzy search lintas modul (solusi permanen `TD-03`).

### LP-12: Laravel Pennant

- **Branch usulan:** `feat/pennant-feature-flags`
- **Trigger:** Dibutuhkan rollout fitur bertahap per unit kerja atau workspace di produksi tanpa redeploy kode.

### LP-13: Laravel Horizon

- **Branch usulan:** `chore/horizon-queue`
- **Trigger:** Beban Redis queue meningkat dan tim membutuhkan dashboard monitoring, retry massal, serta auto-scaling worker di luar auto-management Laravel Cloud.

### LP-14: Laravel Octane (FrankenPHP)

- **Branch usulan:** `perf/octane-frankenphp`
- **Trigger:** Bottleneck throughput PHP-FPM terbukti di metrik produksi; wajib audit seluruh static/singleton state selain `WorkloadAccessChecker::flushRequestCache()`.

### LP-15: Laravel Pulse

- **Branch usulan:** `chore/pulse-monitoring`
- **Trigger:** Alternatif dashboard observability self-hosted jika organisasi memutuskan tidak memakai Laravel Nightwatch.
