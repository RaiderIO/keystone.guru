<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('spells', function (Blueprint $table) {
            $table->unsignedBigInteger('duplicate_of_spell_id')->nullable()->after('visibility_set_by_admin_at');
        });
    }

    public function down(): void
    {
        Schema::table('spells', function (Blueprint $table) {
            $table->dropColumn('duplicate_of_spell_id');
        });
    }
};
