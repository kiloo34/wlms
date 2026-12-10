<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Melayani cek jam kerja harian di LogWorkController: WHERE author_id = ? AND started_at >= ? AND started_at < ?
return new class extends Migration
{
    private const INDEX = 'worklog_author_started_idx';

    public function up(): void
    {
        if (Schema::hasIndex('worklogs', ['author_id', 'started_at'])) {
            return;
        }

        Schema::table('worklogs', function (Blueprint $table) {
            $table->index(['author_id', 'started_at'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('worklogs', self::INDEX)) {
            return;
        }

        Schema::table('worklogs', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }
};
