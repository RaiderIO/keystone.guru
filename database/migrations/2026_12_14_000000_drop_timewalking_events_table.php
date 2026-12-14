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
        Schema::dropIfExists('timewalking_events');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('timewalking_events')) {
            Schema::create('timewalking_events', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->integer('expansion_id')->index();
                $table->string('key')->index();
                $table->string('name');
                $table->timestamp('start')->useCurrent()->useCurrentOnUpdate();
                $table->integer('start_duration_weeks');
                $table->integer('week_interval');
            });
        }
    }
};
