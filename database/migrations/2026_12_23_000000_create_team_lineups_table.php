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
        Schema::create('team_lineups', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('team_id');
            $table->string('name', 80);
            $table->timestamps();

            $table->index('team_id', 'team_lineups_team_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('team_lineups');
    }
};
