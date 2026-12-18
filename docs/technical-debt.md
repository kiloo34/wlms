# Technical Debt Ledger (PR Backlog)

Daftar technical debt yang sengaja ditunda agar dikerjakan pada branch & PR terpisah tanpa mengganggu rilis utama.

---

## TD-01: Bersihkan `DB::` di 8 Workload Form Requests (Selesai)

- Diselesaikan pada branch `refactor/workload-requests-db`: seluruh cek `DB::` di 8 Form Request `Workload` dipindahkan ke helper `WorkloadAccessChecker` dan ke-8 entri dihapus dari allowlist `tests/Arch/ArchitectureTest.php`.

## TD-02: Bersihkan `DB::` di Controller Modul Collaboration, Identity & Notification (Selesai)

- Diselesaikan lewat 3 spesialis modul (`Collaboration`, `Identity`, `Notification`): seluruh query & transaksi `DB::` dipindah ke `Application/Queries` & `UseCases`, dan seluruh allowlist `DB` facade di [`tests/Arch/ArchitectureTest.php`](../tests/Arch/ArchitectureTest.php) dikosongkan (`0` pengecualian).

## TD-03: Similar Issues Search via `pg_trgm` / Full-Text Search

- **Lokasi:** [`IssueLinkController.php:L35`](../app/Modules/Workload/Presentation/Http/Controllers/IssueLinkController.php#L35)
- **Branch usulan:** `perf/similar-issues-pg-trgm`
- **Trigger:** Jumlah issue dalam 1 proyek melewati **5.000** atau dipakai di luar `IssueLinkController`.

## TD-04: Index Komposit Board & Backlog Parsial (Bersyarat)

- **Branch usulan:** `perf/issue-board-idx`
- **Trigger:** `EXPLAIN ANALYZE` menunjukkan sequential scan pada tabel `issues` (> 50.000 baris).

## TD-05: Cache Dashboard 60 Detik (Opsional)

- **Branch usulan:** `perf/cache-dashboard`
- **Trigger:** Metrik Nightwatch menunjukkan endpoint `/dashboard` masuk daftar slow requests di produksi.
