# Technical Debt Ledger (PR Backlog)

Daftar technical debt yang sengaja ditunda agar dikerjakan pada branch & PR terpisah tanpa mengganggu rilis utama.

---

## TD-01: Bersihkan `DB::` di 8 Workload Form Requests (Selesai)

- Diselesaikan pada branch `refactor/workload-requests-db`: seluruh cek `DB::` di 8 Form Request `Workload` dipindahkan ke helper `WorkloadAccessChecker` dan ke-8 entri dihapus dari allowlist `tests/Arch/ArchitectureTest.php`.

## TD-02: Bersihkan `DB::` di Controller Modul Collaboration, Identity & Notification (Selesai)

- Diselesaikan lewat 3 spesialis modul (`Collaboration`, `Identity`, `Notification`): seluruh query & transaksi `DB::` dipindah ke `Application/Queries` & `UseCases`, dan seluruh allowlist `DB` facade di [`tests/Arch/ArchitectureTest.php`](../tests/Arch/ArchitectureTest.php) dikosongkan (`0` pengecualian).

## TD-03: Similar Issues Search via `pg_trgm` / Full-Text Search

- **Lokasi:** [`IssueLinkController.php:L38`](../app/Modules/Workload/Presentation/Http/Controllers/IssueLinkController.php#L38)
- **Branch usulan:** `perf/similar-issues-pg-trgm`
- **Trigger:** Jumlah issue dalam 1 proyek melewati **5.000** atau dipakai di luar `IssueLinkController`.

## TD-04: Index Komposit Board & Backlog Parsial (Bersyarat)

- **Branch usulan:** `perf/issue-board-idx`
- **Trigger:** `EXPLAIN ANALYZE` menunjukkan sequential scan pada tabel `issues` (> 50.000 baris).

## TD-05: Cache Dashboard 60 Detik (Opsional)

- **Branch usulan:** `perf/cache-dashboard`
- **Trigger:** Metrik Nightwatch menunjukkan endpoint `/dashboard` masuk daftar slow requests di produksi.

## TD-06: Paginasi Antrean SLA & Aging (> 200 Open Breaches)

- **Lokasi:** [`GetSlaAgingReportQuery.php:L243`](../app/Modules/Workload/Application/Queries/GetSlaAgingReportQuery.php#L243)
- **Branch usulan:** `perf/sla-aging-pagination`
- **Trigger:** Jumlah tugas terbuka melewati **200** item sehingga daftar/ekspor tidak terpotong batas hard cap 200 baris.

## TD-07: Streaming Chunked Export Log Akses & Audit (> 5.000 Baris)

- **Lokasi:** [`AccessAuditController.php:L63`](../app/Modules/Identity/Presentation/Http/Controllers/Admin/AccessAuditController.php#L63) dan [`AccessAuditController.php:L100`](../app/Modules/Identity/Presentation/Http/Controllers/Admin/AccessAuditController.php#L100)
- **Branch usulan:** `perf/audit-export-streaming`
- **Trigger:** Volume ekspor `user_access_logs` atau `audit_logs` melewati **5.000** baris per unduhan (pindah dari `FromArray` ke `FromQuery` / chunked streaming).

## TD-08: Bersihkan 64 Warning Lint Frontend (`oxlint` / `vp check`)

- **Branch usulan:** `chore/frontend-lint-warnings`
- **Trigger:** Sebelum mengaktifkan `denyWarnings: true` di `vite.config.ts` (mayoritas `no-unused-vars`, `no-redundant-type-constituents`, `unbound-method` pada file TSX lama).

## TD-09: Error Tracking Produksi (Sentry / Laravel Nightwatch) (Selesai - Nightwatch dikonfigurasi, token diisi saat deploy)

- **Branch usulan:** `chore/error-tracking`
- **Trigger:** Sebelum go-live penuh agar error runtime dan slow request `/dashboard` terukur.
