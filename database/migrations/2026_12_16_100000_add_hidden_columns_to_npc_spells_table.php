<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('npc_spells', function (Blueprint $table) {
            $table->boolean('hidden_for_npc')->default(false)->after('spell_id');
            // Set when an admin toggles `hidden_for_npc` by hand; npc:hideduplicatespells never writes such a row
            $table->timestamp('hidden_manually_set_at')->nullable()->after('hidden_for_npc');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('npc_spells', function (Blueprint $table) {
            $table->dropColumn(['hidden_for_npc', 'hidden_manually_set_at']);
        });
    }
};
