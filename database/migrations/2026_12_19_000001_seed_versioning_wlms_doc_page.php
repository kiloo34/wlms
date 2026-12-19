<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const CATEGORY_SLUG = 'tata-kelola-rilis';

    private const PAGE_SLUG = 'versioning-wlms';

    public function up(): void
    {
        if (! Schema::hasTable('doc_categories') || ! Schema::hasTable('doc_pages')) {
            return;
        }

        $now = now();

        $category = DB::table('doc_categories')
            ->where('slug', self::CATEGORY_SLUG)
            ->first();

        if ($category === null) {
            $categoryId = (string) Str::uuid();
            $nextCategoryOrder = (int) (DB::table('doc_categories')->max('order') ?? 0) + 1;

            DB::table('doc_categories')->insert([
                'id' => $categoryId,
                'name' => 'Tata Kelola & Rilis',
                'slug' => self::CATEGORY_SLUG,
                'order' => $nextCategoryOrder,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $categoryId = (string) $category->id;
        }

        $existingPage = DB::table('doc_pages')
            ->where('slug', self::PAGE_SLUG)
            ->exists();

        if ($existingPage) {
            return;
        }

        $nextPageOrder = (int) (DB::table('doc_pages')
            ->where('category_id', $categoryId)
            ->max('order') ?? 0) + 1;

        DB::table('doc_pages')->insert([
            'id' => (string) Str::uuid(),
            'category_id' => $categoryId,
            'title' => 'Panduan Versioning WLMS (SemVer)',
            'slug' => self::PAGE_SLUG,
            'content' => json_encode($this->buildDocumentContent(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'order' => $nextPageOrder,
            'is_published' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('doc_pages') || ! Schema::hasTable('doc_categories')) {
            return;
        }

        DB::table('doc_pages')
            ->where('slug', self::PAGE_SLUG)
            ->delete();

        $category = DB::table('doc_categories')
            ->where('slug', self::CATEGORY_SLUG)
            ->first();

        if ($category !== null) {
            $hasRemainingPages = DB::table('doc_pages')
                ->where('category_id', $category->id)
                ->exists();

            if (! $hasRemainingPages) {
                DB::table('doc_categories')
                    ->where('id', $category->id)
                    ->delete();
            }
        }
    }

    /**
     * Build TipTap StarterKit-compatible ProseMirror JSON content.
     *
     * @return array<string, mixed>
     */
    private function buildDocumentContent(): array
    {
        return [
            'type' => 'doc',
            'content' => [
                $this->heading(2, '1. Arti Format Versi vMAJOR.MINOR.PATCH'),
                $this->paragraph([
                    $this->text('WLMS menggunakan standar '),
                    $this->bold('Semantic Versioning (SemVer)'),
                    $this->text(' dengan format '),
                    $this->code('vMAJOR.MINOR.PATCH'),
                    $this->text(' (contoh: '),
                    $this->code('v1.4.2'),
                    $this->text(') agar setiap rilis produksi mudah dilacak untuk kebutuhan UAT, audit, dan rollback.'),
                ]),
                $this->bulletList([
                    [
                        $this->bold('MAJOR (contoh: 1 → 2): '),
                        $this->text('Perubahan besar yang memutus cara pakai lama (misalnya perombakan total skema RBAC atau perubahan struktur workspace yang memerlukan migrasi alur kerja).'),
                    ],
                    [
                        $this->bold('MINOR (contoh: 1.4 → 1.5): '),
                        $this->text('Penambahan fitur baru tanpa merusak fitur lama (misalnya Live Chat, Laporan SLA & Aging, Export CSV/XLSX).'),
                    ],
                    [
                        $this->bold('PATCH (contoh: 1.4.2 → 1.4.3): '),
                        $this->text('Perbaikan bug atau peningkatan keamanan/stabilitas tanpa fitur baru (misalnya perbaikan cache lookup atau query PostgreSQL).'),
                    ],
                ]),
                $this->paragraph([
                    $this->bold('Aturan reset: '),
                    $this->text('Setiap kali angka di sebelah kiri naik, seluruh angka di sebelah kanannya kembali ke '),
                    $this->code('0'),
                    $this->text('.'),
                ]),
                $this->codeBlock(
                    "v1.4.2 ──(bug fix)──────────▶ v1.4.3\n".
                    "v1.4.2 ──(fitur baru)───────▶ v1.5.0\n".
                    'v1.4.2 ──(breaking change)──▶ v2.0.0'
                ),

                $this->heading(2, '2. Alur Branch & Posisi Git Tag'),
                $this->paragraph([
                    $this->text('Tag rilis '),
                    $this->bold('hanya dibuat di branch main'),
                    $this->text(', tepat setelah reviewer melakukan merge dari '),
                    $this->code('qa → main'),
                    $this->text('. Branch '),
                    $this->code('dev'),
                    $this->text(' dan '),
                    $this->code('qa'),
                    $this->text(' tidak diberi tag rilis.'),
                ]),
                $this->codeBlock(
                    "feat/* atau fix/*\n".
                    "   │\n".
                    "   ▼ (PR + review)\n".
                    "  dev ──(CI lulus, auto PR)──▶ qa ──(UAT lulus, merge manual reviewer)──▶ main\n".
                    "                                                                           │\n".
                    "                                                                           ▼ (git tag)\n".
                    '                                                                        v1.5.0 ──▶ Deploy Produksi'
                ),

                $this->heading(2, '3. Contoh Riwayat Rilis WLMS'),
                $this->codeBlock(
                    "v1.0.0  Go-live awal baseline WLMS\n".
                    "  └─▶ v1.1.0  Fitur Live Chat\n".
                    "        └─▶ v1.1.1  Fix bubble chat realtime\n".
                    "              └─▶ v1.2.0  Laporan SLA & Aging + Sprint Burndown\n".
                    "                    └─▶ v1.3.0  Audit Log + Export CSV/XLSX\n".
                    "                          └─▶ v1.3.1  Fix cache priorities lookup\n".
                    '                                └─▶ v1.4.0  Optimasi Platform Laravel (Wave 1 & 2)'
                ),

                $this->heading(2, '4. Langkah Rilis (Step-by-Step)'),
                $this->orderedList([
                    [
                        $this->bold('Developer merge ke dev: '),
                        $this->text('Seluruh fitur atau perbaikan bug dikerjakan di branch terpisah lalu di-merge ke '),
                        $this->code('dev'),
                        $this->text('.'),
                    ],
                    [
                        $this->bold('CI otomatis memverifikasi dev: '),
                        $this->text('GitHub Actions menjalankan test backend, static analysis, lint, dan build frontend. Jika seluruh gate lulus, PR otomatis dari '),
                        $this->code('dev → qa'),
                        $this->text(' dibuat.'),
                    ],
                    [
                        $this->bold('Merge ke qa & pelaksanaan UAT: '),
                        $this->text('Developer merge PR ke '),
                        $this->code('qa'),
                        $this->text(', lalu tim QA/reviewer melakukan UAT pada environment QA.'),
                    ],
                    [
                        $this->bold('Reviewer merge qa → main: '),
                        $this->text('Setelah UAT disetujui, reviewer melakukan merge manual dari '),
                        $this->code('qa'),
                        $this->text(' ke '),
                        $this->code('main'),
                        $this->text('.'),
                    ],
                    [
                        $this->bold('Buat Git Tag & GitHub Release: '),
                        $this->text('Reviewer menandai commit terbaru di '),
                        $this->code('main'),
                        $this->text(' dengan tag SemVer baru melalui GitHub Releases ('),
                        $this->code('Generate release notes'),
                        $this->text(') atau perintah CLI di bawah ini.'),
                    ],
                ]),
                $this->codeBlock(
                    "git checkout main && git pull\n".
                    "git tag -a v1.5.0 -m \"v1.5.0: Ringkasan rilis\"\n".
                    'git push origin v1.5.0'
                ),

                $this->heading(2, '5. Cara Menentukan Nomor Versi Berikutnya'),
                $this->codeBlock(
                    "Apa isi rilis ini?\n".
                    " ├─ Ada perubahan yang memutus alur/kompatibilitas lama? ──▶ Naikkan MAJOR (v1.4.2 → v2.0.0)\n".
                    " ├─ Ada minimal 1 fitur baru?                            ──▶ Naikkan MINOR (v1.4.2 → v1.5.0)\n".
                    ' └─ Hanya perbaikan bug / keamanan / konfigurasi?        ──▶ Naikkan PATCH (v1.4.2 → v1.4.3)'
                ),

                $this->heading(2, '6. Alur Hotfix Darurat di Produksi'),
                $this->paragraph([
                    $this->text('Jika ditemukan bug kritis di produksi (misalnya pada '),
                    $this->code('v1.5.0'),
                    $this->text('), buat branch '),
                    $this->code('hotfix/*'),
                    $this->text(' dari '),
                    $this->code('main'),
                    $this->text(', uji cepat di '),
                    $this->code('qa'),
                    $this->text(', merge ke '),
                    $this->code('main'),
                    $this->text(', lalu naikkan angka PATCH menjadi '),
                    $this->code('v1.5.1'),
                    $this->text('.'),
                ]),
                $this->codeBlock(
                    "main (v1.5.0) ──▶ hotfix/login-error ──▶ qa ──▶ main ──▶ tag v1.5.1\n".
                    '                                                  └──▶ sync balik ke dev'
                ),
                $this->blockquote([
                    $this->bold('Penting: '),
                    $this->text('Setelah hotfix masuk ke '),
                    $this->code('main'),
                    $this->text(', wajib lakukan sync balik ke '),
                    $this->code('dev'),
                    $this->text(' agar perbaikan darurat tidak tertimpa pada rilis berikutnya.'),
                ]),

                $this->heading(2, '7. Manfaat Langsung untuk Operasional & Audit WLMS'),
                $this->bulletList([
                    [
                        $this->bold('Berita Acara UAT & Audit: '),
                        $this->text('Menyatakan secara tegas versi yang diuji dan naik produksi (misalnya "UAT lulus pada v1.5.0").'),
                    ],
                    [
                        $this->bold('Rollback Cepat: '),
                        $this->text('Tim dapat mengembalikan deploy ke tag stabil sebelumnya (misalnya '),
                        $this->code('v1.4.0'),
                        $this->text(') apabila ditemukan insiden pasca-rilis.'),
                    ],
                    [
                        $this->bold('Korelasi Laravel Nightwatch: '),
                        $this->text('Mengisi '),
                        $this->code('NIGHTWATCH_DEPLOY=v1.5.0'),
                        $this->text(' saat deploy memudahkan pelacakan error mulai muncul sejak rilis mana.'),
                    ],
                    [
                        $this->bold('Transparansi Perubahan: '),
                        $this->text('Catatan rilis di GitHub Releases merangkum seluruh PR yang masuk pada tiap versi secara otomatis.'),
                    ],
                ]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function heading(int $level, string $text): array
    {
        return [
            'type' => 'heading',
            'attrs' => ['level' => $level],
            'content' => [$this->text($text)],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @return array<string, mixed>
     */
    private function paragraph(array $content): array
    {
        return [
            'type' => 'paragraph',
            'content' => $content,
        ];
    }

    /**
     * @param  list<list<array<string, mixed>>>  $items
     * @return array<string, mixed>
     */
    private function bulletList(array $items): array
    {
        return [
            'type' => 'bulletList',
            'content' => array_map(fn (array $item): array => [
                'type' => 'listItem',
                'content' => [$this->paragraph($item)],
            ], $items),
        ];
    }

    /**
     * @param  list<list<array<string, mixed>>>  $items
     * @return array<string, mixed>
     */
    private function orderedList(array $items): array
    {
        return [
            'type' => 'orderedList',
            'content' => array_map(fn (array $item): array => [
                'type' => 'listItem',
                'content' => [$this->paragraph($item)],
            ], $items),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function codeBlock(string $code): array
    {
        return [
            'type' => 'codeBlock',
            'content' => [$this->text($code)],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @return array<string, mixed>
     */
    private function blockquote(array $content): array
    {
        return [
            'type' => 'blockquote',
            'content' => [$this->paragraph($content)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function text(string $text): array
    {
        return [
            'type' => 'text',
            'text' => $text,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bold(string $text): array
    {
        return [
            'type' => 'text',
            'marks' => [['type' => 'bold']],
            'text' => $text,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function code(string $text): array
    {
        return [
            'type' => 'text',
            'marks' => [['type' => 'code']],
            'text' => $text,
        ];
    }
};
