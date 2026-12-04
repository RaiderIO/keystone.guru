<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('notification_messages', function (Blueprint $table) {
            $table->timestamp('delivered_at')->nullable()->after('expires_at');
        });

        DB::table('notification_messages')->whereNull('delivered_at')->update(['delivered_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('notification_messages', function (Blueprint $table) {
            $table->dropColumn('delivered_at');
        });
    }
};
