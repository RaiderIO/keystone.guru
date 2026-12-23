<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_characters', function (Blueprint $table) {
            $table->dateTime('best_runs_attempted_at')->nullable();
            $table->dateTime('best_runs_checked_at')->nullable();
            $table->dateTime('best_runs_history_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_characters', function (Blueprint $table) {
            $table->dropColumn(['best_runs_attempted_at', 'best_runs_checked_at', 'best_runs_history_checked_at']);
        });
    }
};
