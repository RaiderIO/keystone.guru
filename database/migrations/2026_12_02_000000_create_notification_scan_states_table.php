<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('notification_scan_states', function (Blueprint $table) {
            $table->increments('id');
            $table->string('key', 64);
            $table->integer('last_seen_id')->nullable();
            $table->integer('observed_max_id')->nullable();
            $table->timestamp('observed_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();

            $table->unique('key', 'nss_key_unq');
        });

        // Start at what is already there, so the first scan on an existing database announces
        // nothing. On an empty database the watermark stays null, and the first scan adopts
        // whatever the seeder has inserted by then without announcing it either
        $now = Carbon::now();
        DB::table('notification_scan_states')->insert([
            'key'          => 'mapping_versions',
            'last_seen_id' => DB::table('mapping_versions')->max('id'),
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_scan_states');
    }
};
