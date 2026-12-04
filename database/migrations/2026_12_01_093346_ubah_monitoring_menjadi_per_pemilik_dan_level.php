<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NAMA_UNIQUE_LAMA = [
        'monitoring_id_periode_id_indikator_sub_kegiatan_unique',
        'monitoring_periode_indikator_unique',
    ];

    public function up(): void
    {

        DB::table('file_pelaporan')->delete();
        DB::table('monitoring')->delete();

        Schema::table('monitoring', function (Blueprint $table) {
            $table->unsignedBigInteger('id_user')->after('id_monitoring');
            $table->enum('level', ['manager', 'asmen', 'staff'])->after('id_user');
            $table->unsignedBigInteger('id_indikator_program')->nullable()->after('id_periode');
            $table->unsignedBigInteger('id_indikator_kegiatan')->nullable()->after('id_indikator_program');

            $table->foreign('id_user')
                ->references('id_user')
                ->on('users');

            $table->foreign('id_indikator_program')
                ->references('id_indikator_program')
                ->on('indikator_program');

            $table->foreign('id_indikator_kegiatan')
                ->references('id_indikator_kegiatan')
                ->on('indikator_kegiatan');

            $table->unique(
                ['id_periode', 'id_user', 'id_indikator_program'],
                'monitoring_periode_pemilik_program_unique'
            );
            $table->unique(
                ['id_periode', 'id_user', 'id_indikator_kegiatan'],
                'monitoring_periode_pemilik_kegiatan_unique'
            );
            $table->unique(
                ['id_periode', 'id_user', 'id_indikator_sub_kegiatan'],
                'monitoring_periode_pemilik_sub_kegiatan_unique'
            );
        });

        Schema::table('monitoring', function (Blueprint $table) {
            $table->unsignedBigInteger('id_indikator_sub_kegiatan')->nullable()->change();
        });

        $daftarIndexTersedia = array_map('strtolower', Schema::getIndexListing('monitoring'));

        Schema::table('monitoring', function (Blueprint $table) use ($daftarIndexTersedia) {
            foreach (self::NAMA_UNIQUE_LAMA as $namaUniqueLama) {
                if (in_array($namaUniqueLama, $daftarIndexTersedia, true)) {
                    $table->dropUnique($namaUniqueLama);
                }
            }
        });
    }

    public function down(): void
    {

        DB::table('file_pelaporan')->delete();
        DB::table('monitoring')->delete();

        Schema::table('monitoring', function (Blueprint $table) {
            $table->unique(
                ['id_periode', 'id_indikator_sub_kegiatan'],
                'monitoring_periode_indikator_unique'
            );
        });

        Schema::table('monitoring', function (Blueprint $table) {
            $table->dropUnique('monitoring_periode_pemilik_program_unique');
            $table->dropUnique('monitoring_periode_pemilik_kegiatan_unique');
            $table->dropUnique('monitoring_periode_pemilik_sub_kegiatan_unique');

            $table->dropForeign(['id_user']);
            $table->dropForeign(['id_indikator_program']);
            $table->dropForeign(['id_indikator_kegiatan']);
        });

        Schema::table('monitoring', function (Blueprint $table) {
            $table->dropColumn([
                'id_user',
                'level',
                'id_indikator_program',
                'id_indikator_kegiatan',
            ]);
        });

        Schema::table('monitoring', function (Blueprint $table) {
            $table->unsignedBigInteger('id_indikator_sub_kegiatan')->nullable(false)->change();
        });
    }
};
