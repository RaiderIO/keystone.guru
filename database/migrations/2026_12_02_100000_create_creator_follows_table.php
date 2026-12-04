<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('creator_follows', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->integer('creator_user_id');
            $table->timestamp('created_at')->nullable();

            // The user_id prefix also serves the per-follower lookups
            $table->unique(['user_id', 'creator_user_id'], 'cf_user_creator_unq');
            $table->index('creator_user_id', 'cf_creator_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_follows');
    }
};
