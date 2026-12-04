<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitoring', function (Blueprint $table) {
            $table->text('capaian')->nullable()->change();
            $table->text('upaya')->nullable()->change();
            $table->text('keterangan')->nullable()->change();
            $table->text('identifikasi')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('monitoring', function (Blueprint $table) {
            $table->string('capaian', 255)->nullable()->change();
        });
    }
};
