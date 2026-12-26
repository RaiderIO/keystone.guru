<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_characters', function (Blueprint $table) {
            $table->decimal('mythic_plus_score', 6, 1)->nullable();
            $table->char('mythic_plus_score_color', 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_characters', function (Blueprint $table) {
            $table->dropColumn(['mythic_plus_score', 'mythic_plus_score_color']);
        });
    }
};
