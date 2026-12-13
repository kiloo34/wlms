# Technical Debt Ledger (PR Backlog)

Daftar technical debt yang sengaja ditunda agar dikerjakan pada branch & PR terpisah tanpa mengganggu rilis utama.

---

## TD-01: Bersihkan `DB::` di 8 Workload Form Requests

- **Branch usulan:** `refactor/workload-requests-db`
- **Target file (`app/Modules/Workload/Presentation/Http/Requests/`):**
    - `ArchiveWorkspaceHttpRequest.php`
    - `CreateIssueHttpRequest.php`
    - `CreateWorkspaceHttpRequest.php`
    - `DeleteIssueHttpRequest.php`
    - `GetProjectAnalyticsHttpRequest.php`
    - `TransitionIssueHttpRequest.php`
    - `UpdateIssueHttpRequest.php`
    - `UpdateWorkspaceHttpRequest.php`
- **Rencana:** Pindahkan cek eksistensi & otorisasi ke helper `WorkloadAccessChecker`, lalu hapus ke-8 class dari allowlist [`tests/Arch/ArchitectureTest.php`](../tests/Arch/ArchitectureTest.php).
- **Syarat selesai:** Pest 100% hijau, PHPStan 0 error, allowlist Arch Test berkurang 8 entri.

## TD-02: Bersihkan `DB::` di Controller Modul Collaboration, Identity & Notification

- **Branch usulan:** `refactor/other-modules-presentation-db`
- **Target file:**
    - `Collaboration`: `AddCommentController`, `EditCommentController`, `GetIssueTimelineController`
    - `Identity`: `OrgUnitController`, `MenuController`, `RoleController`, `UserController`, `UserRoleController`, `SecurityController`
    - `Notification`: `MarkNotificationsReadController`
- **Rencana:** Pindahkan query/mutasi langsung ke `Application/Queries` & `UseCases` masing-masing modul, lalu kosongkan allowlist `DB` facade di [`tests/Arch/ArchitectureTest.php`](../tests/Arch/ArchitectureTest.php).
- **Syarat selesai:** Allowlist `DB` facade di `ArchitectureTest.php` menjadi kosong (`0` pengecualian).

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
