<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_battle_net_accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->unsignedBigInteger('battle_net_account_id');
            $table->string('battletag');
            $table->integer('game_server_region_id');
            $table->string('scope');
            $table->dateTime('linked_at');
            $table->dateTime('characters_synced_at')->nullable();

            $table->unique('user_id', 'ubna_user_unq');
            $table->unique('battle_net_account_id', 'ubna_account_unq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_battle_net_accounts');
    }
};
