<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_characters', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->integer('user_battle_net_account_id');
            $table->integer('game_server_region_id');
            $table->unsignedBigInteger('blizzard_character_id');
            $table->string('realm_slug');
            $table->string('realm_name');
            $table->string('name');
            $table->integer('character_class_id');
            $table->integer('character_race_id');
            $table->integer('faction_id');
            $table->unsignedSmallInteger('level');
            $table->integer('public_user_id')->nullable();
            $table->dateTime('synced_at');

            // Blizzard's character ids are only unique within a realm
            $table->unique(['game_server_region_id', 'realm_slug', 'blizzard_character_id'], 'uc_region_realm_character_unq');
            $table->unique('public_user_id', 'uc_public_user_unq');
            $table->index('user_id', 'uc_user_idx');
            $table->index('user_battle_net_account_id', 'uc_account_idx');
        });

        DB::statement(
            'ALTER TABLE `user_characters` ADD CONSTRAINT `uc_public_user_is_owner_chk` CHECK (`public_user_id` IS NULL OR `public_user_id` = `user_id`)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('user_characters');
    }
};
