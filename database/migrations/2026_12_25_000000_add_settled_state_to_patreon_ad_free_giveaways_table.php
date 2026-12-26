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
        Schema::table('patreon_ad_free_giveaways', function (Blueprint $table) {
            $table->boolean('settled_active')->nullable()->after('receiver_user_id');
            $table->timestamp('unsettled_since')->nullable()->after('settled_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patreon_ad_free_giveaways', function (Blueprint $table) {
            $table->dropColumn(['settled_active', 'unsettled_since']);
        });
    }
};
