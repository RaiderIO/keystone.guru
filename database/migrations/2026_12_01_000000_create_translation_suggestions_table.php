<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('translation_suggestions', function (Blueprint $table) {
            $table->id();
            $table->string('project', 64);
            $table->string('locale', 16);
            $table->string('key');
            $table->text('source');
            $table->text('suggestion');
            $table->unsignedInteger('user_id');
            $table->timestamps();

            $table->index(['project', 'locale', 'key'], 'translation_suggestions_key_index');
            $table->index('user_id', 'translation_suggestions_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_suggestions');
    }
};
