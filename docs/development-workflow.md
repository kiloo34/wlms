# WLMS Development & Release Workflow SOP

Standar operasional pengembangan fitur, pengendalian branch, verifikasi kualitas, hingga rilis produksi menggunakan **Semantic Versioning (SemVer)** di WLMS.

---

## 1. Aturan Dasar & Larangan

- **Dilarang push atau commit langsung ke `main`, `qa`, maupun `dev`.**
- Seluruh perubahan wajib masuk melalui **Pull Request** dengan **CI hijau** dan **approval Reviewer**.
- Satu-satunya jalur masuk ke `main` adalah dari branch **`qa`** (rilis normal) atau **`hotfix/*`** (insiden darurat produksi), dikunci oleh job `Enforce Branch Flow (main <- qa)` di [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) dan GitHub Branch Rulesets.

---

## 2. Alur End-to-End: Feature Develop sampai Release

```text
1. Sync dev       : git checkout dev && git pull origin dev
2. Buat branch    : git checkout -b feat/<nama-fitur> dev
3. Develop + Test : implementasi + lolos semua gate lokal
4. PR ke dev      : buka PR feat/* → dev (CI lulus + 1 approval → merge)
5. CI di dev      : GitHub Actions uji static-analysis + Pest (PostgreSQL)
6. Auto-PR ke qa  : GitHub Actions otomatis buat PR "promote dev to qa"
7. Merge & CI qa  : Developer merge PR ke qa → CI lulus → auto-PR qa → main
8. UAT & Merge    : Tim UAT di qa → Reviewer approve & merge manual PR qa → main
9. Tag & Release  : Reviewer buat tag vX.Y.Z di main + GitHub Release Notes
10. Deploy & Cek  : Laravel Cloud deploy main + set NIGHTWATCH_DEPLOY=vX.Y.Z
```

---

## 3. Penamaan Branch

- **Dari `dev` (alur normal):**
    - `feat/<slug>` — fitur baru
    - `fix/<slug>` — perbaikan bug non-darurat
    - `refactor/<slug>` — restrukturisasi kode tanpa ubah perilaku
    - `perf/<slug>` — optimasi performa
    - `chore/<slug>` — CI, dependency, maintenance
    - `docs/<slug>` — dokumentasi & SOP
    - `style/<slug>` — pemolesan UI/UX
- **Dari `main` (khusus darurat produksi):**
    - `hotfix/<slug>` — perbaikan insiden kritis produksi

---

## 4. Gate Kualitas Wajib Sebelum PR

### Backend (PHP / Laravel)

```bash
./vendor/bin/pint --test
./vendor/bin/phpstan analyse --memory-limit=2G
php artisan test
```

### Frontend (React / TypeScript / Vite+)

```bash
npm run check
npm run types:check
npx vitest run
npm run build
```

---

## 5. Aturan SemVer & Rilis (`vMAJOR.MINOR.PATCH`)

- **PATCH** (`v1.0.0 → v1.0.1`): hanya perbaikan bug, patch keamanan, atau hotfix.
- **MINOR** (`v1.0.1 → v1.1.0`): ada minimal 1 fitur baru tanpa memutus fitur lama.
- **MAJOR** (`v1.1.0 → v2.0.0`): perubahan besar yang memutus cara pakai/kompatibilitas lama.

Langkah tagging oleh Reviewer setelah `qa → main` di-merge:

```bash
git checkout main && git pull origin main
git tag -a v1.1.0 -m "v1.1.0: <Ringkasan Rilis>"
git push origin v1.1.0
```

Lalu di GitHub → **Releases → Draft a new release** → pilih tag `v1.1.0` → judul `v1.1.0 — <Ringkasan Rilis>` → **Generate release notes** → **Publish release**.

---

## 6. Alur Hotfix Darurat Produksi

1. Buat branch dari `main`: `git checkout -b hotfix/<slug> main`.
2. Perbaiki bug + tambahkan regression test + pastikan semua gate lokal lulus.
3. Buka PR `hotfix/<slug> → main` (wajib lulus seluruh CI check + approval Reviewer).
4. Setelah di-merge ke `main`, buat tag PATCH (`vX.Y.(Z+1)`) dan terbitkan GitHub Release.
5. **Wajib sync balik** `main → qa` dan `main → dev` agar perbaikan darurat tidak tertimpa rilis berikutnya.
