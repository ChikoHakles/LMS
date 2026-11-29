<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            if (! Schema::hasColumn('materials', 'quiz_duration_minutes')) {
                $table->unsignedInteger('quiz_duration_minutes')->nullable()->after('youtube_video_id');
            }
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            if (! Schema::hasColumn('quiz_attempts', 'started_at')) {
                $table->timestamp('started_at')->nullable()->after('status');
            }
            $table->timestamp('submitted_at')->nullable()->change();
        });

        Schema::table('daily_plan_materials', function (Blueprint $table) {
            $table->dropUnique(['daily_plan_id', 'type']);
            $table->dropUnique(['daily_plan_id', 'position']);
            $table->unique(['daily_plan_id', 'material_id'], 'daily_plan_materials_plan_material_unique');
            $table->index(['daily_plan_id', 'position'], 'daily_plan_materials_plan_position_index');
        });
    }

    public function down(): void
    {
        Schema::table('daily_plan_materials', function (Blueprint $table) {
            $table->dropIndex('daily_plan_materials_plan_position_index');
            $table->dropUnique('daily_plan_materials_plan_material_unique');
            $table->unique(['daily_plan_id', 'type']);
            $table->unique(['daily_plan_id', 'position']);
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            if (Schema::hasColumn('quiz_attempts', 'started_at')) {
                $table->dropColumn('started_at');
            }
            $table->timestamp('submitted_at')->nullable(false)->change();
        });

        Schema::table('materials', function (Blueprint $table) {
            if (Schema::hasColumn('materials', 'quiz_duration_minutes')) {
                $table->dropColumn('quiz_duration_minutes');
            }
        });
    }
};
