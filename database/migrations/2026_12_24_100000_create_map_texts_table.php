<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('map_texts', static function (Blueprint $table) {
            $table->id();
            $table->integer('dungeon_route_id');
            $table->integer('floor_id');
            $table->double('lat');
            $table->double('lng');
            $table->string('text', 2000);
            $table->string('color', 7)->default('#ffffff');
            $table->unsignedTinyInteger('font_size')->default(12);
            $table->string('align', 6)->default('left');
            $table->boolean('background')->default(false);
            $table->smallInteger('rotation')->nullable();
            $table->timestamps();

            $table->index(['dungeon_route_id', 'floor_id']);
            $table->index('floor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_texts');
    }
};
