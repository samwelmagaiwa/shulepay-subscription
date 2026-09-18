<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            if (Schema::hasColumn('audit_logs', 'old_values') && ! Schema::hasColumn('audit_logs', 'before')) {
                $table->renameColumn('old_values', 'before');
            }
            if (Schema::hasColumn('audit_logs', 'new_values') && ! Schema::hasColumn('audit_logs', 'after')) {
                $table->renameColumn('new_values', 'after');
            }
            if (! Schema::hasColumn('audit_logs', 'before')) {
                $table->json('before')->nullable()->after('model_id');
            }
            if (! Schema::hasColumn('audit_logs', 'after')) {
                $table->json('after')->nullable()->after('before');
            }
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            if (Schema::hasColumn('audit_logs', 'before')) {
                $table->renameColumn('before', 'old_values');
            }
            if (Schema::hasColumn('audit_logs', 'after')) {
                $table->renameColumn('after', 'new_values');
            }
        });
    }
};
