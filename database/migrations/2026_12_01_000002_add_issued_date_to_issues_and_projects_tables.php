<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ISSUES_INDEX = 'issues_project_issued_date_idx';

    private const PROJECTS_INDEX = 'projects_workspace_issued_date_idx';

    public function up(): void
    {
        Schema::table('issues', function (Blueprint $table): void {
            if (! Schema::hasColumn('issues', 'issued_date')) {
                $table->date('issued_date')->nullable()->after('parent_id');
            }
            if (! Schema::hasIndex('issues', self::ISSUES_INDEX)) {
                $table->index(['project_id', 'issued_date'], self::ISSUES_INDEX);
            }
        });

        Schema::table('projects', function (Blueprint $table): void {
            if (! Schema::hasColumn('projects', 'issued_date')) {
                $table->date('issued_date')->nullable()->after('lead_id');
            }
            if (! Schema::hasIndex('projects', self::PROJECTS_INDEX)) {
                $table->index(['workspace_id', 'issued_date'], self::PROJECTS_INDEX);
            }
        });

        DB::table('issues')
            ->whereNull('issued_date')
            ->whereNotNull('created_at')
            ->update(['issued_date' => DB::raw('DATE(created_at)')]);

        DB::table('projects')
            ->whereNull('issued_date')
            ->whereNotNull('created_at')
            ->update(['issued_date' => DB::raw('DATE(created_at)')]);
    }

    public function down(): void
    {
        Schema::table('issues', function (Blueprint $table): void {
            if (Schema::hasIndex('issues', self::ISSUES_INDEX)) {
                $table->dropIndex(self::ISSUES_INDEX);
            }
            if (Schema::hasColumn('issues', 'issued_date')) {
                $table->dropColumn('issued_date');
            }
        });

        Schema::table('projects', function (Blueprint $table): void {
            if (Schema::hasIndex('projects', self::PROJECTS_INDEX)) {
                $table->dropIndex(self::PROJECTS_INDEX);
            }
            if (Schema::hasColumn('projects', 'issued_date')) {
                $table->dropColumn('issued_date');
            }
        });
    }
};
