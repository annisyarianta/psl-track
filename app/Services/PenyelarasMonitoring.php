<?php

namespace App\Services;

use App\Models\IndikatorKegiatan;
use App\Models\IndikatorProgram;
use App\Models\IndikatorSubKegiatan;
use App\Models\Monitoring;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PenyelarasMonitoring
{
    private const KOLOM_INDIKATOR_PER_LEVEL = [
        Monitoring::LEVEL_MANAGER => 'id_indikator_program',
        Monitoring::LEVEL_ASMEN => 'id_indikator_kegiatan',
        Monitoring::LEVEL_STAFF => 'id_indikator_sub_kegiatan',
    ];

    private const RELASI_INDIKATOR_PROGRAM_KE_TAHUN = 'program.indikatorInisiatif.sasaranInisiatif.indikatorKpi.sasaranStrategis.tahun';
    public function sediakanBaris(User $pemilik, string $level, Collection $daftarPeriode): int
    {
        $kolomIndikator = self::KOLOM_INDIKATOR_PER_LEVEL[$level];

        $kunciBarisSudahAda = Monitoring::where('id_user', $pemilik->id_user)
            ->where('level', $level)
            ->whereIn('id_periode', $daftarPeriode->pluck('id_periode'))
            ->get(['id_periode', $kolomIndikator])
            ->map(fn(Monitoring $barisMonitoring) => $this->buatKunci(
                $barisMonitoring->id_periode,
                $barisMonitoring->{$kolomIndikator}
            ))
            ->flip();

        $waktuSekarang = now()->toDateTimeString();
        $daftarBarisBaru = [];

        foreach ($this->ambilDaftarIndikator($pemilik, $level) as $indikator) {
            $jenisPeriode = $indikator->ambilIndikatorProgram()->periode_pengukuran;
            $idTahun = $indikator->ambilIdTahun();

            $daftarPeriodeSesuai = $daftarPeriode
                ->where('id_tahun', $idTahun)
                ->where('jenis_periode', $jenisPeriode);

            foreach ($daftarPeriodeSesuai as $periode) {
                $idIndikator = $indikator->getKey();

                if ($kunciBarisSudahAda->has($this->buatKunci($periode->id_periode, $idIndikator))) {
                    continue;
                }

                $barisBaru = [
                    'id_user' => $pemilik->id_user,
                    'level' => $level,
                    'id_periode' => $periode->id_periode,
                    'id_indikator_program' => null,
                    'id_indikator_kegiatan' => null,
                    'id_indikator_sub_kegiatan' => null,
                    'status' => $level === Monitoring::LEVEL_STAFF ? 'notstarted' : null,
                    'last_updated_by' => $pemilik->id_user,
                    'last_updated_at' => $waktuSekarang,
                ];
                $barisBaru[$kolomIndikator] = $idIndikator;

                $daftarBarisBaru[] = $barisBaru;
            }
        }

        if ($daftarBarisBaru !== []) {

            Monitoring::insertOrIgnore($daftarBarisBaru);
        }

        return count($daftarBarisBaru);
    }


    public function queryBarisDiBawah(IndikatorProgram $indikatorProgram): Builder
    {
        $idIndikatorProgram = $indikatorProgram->id_indikator_program;

        return Monitoring::where(function (Builder $query) use ($idIndikatorProgram) {
            $query->where('id_indikator_program', $idIndikatorProgram)
                ->orWhereHas(
                    'indikatorKegiatan.kegiatan',
                    fn(Builder $queryKegiatan) => $queryKegiatan->where('id_indikator_program', $idIndikatorProgram)
                )
                ->orWhereHas(
                    'indikatorSubKegiatan.subKegiatan.indikatorKegiatan.kegiatan',
                    fn(Builder $queryKegiatan) => $queryKegiatan->where('id_indikator_program', $idIndikatorProgram)
                );
        });
    }

    public function hitungBarisTerisiDiBawah(IndikatorProgram $indikatorProgram): int
    {
        return $this->queryBarisDiBawah($indikatorProgram)
            ->get()
            ->filter(fn(Monitoring $barisMonitoring) => $barisMonitoring->sudahTerisi())
            ->count();
    }

    public function hapusBarisBelumTerisiDiBawah(IndikatorProgram $indikatorProgram): int
    {
        $jumlahDihapus = 0;

        $this->queryBarisDiBawah($indikatorProgram)
            ->get()
            ->each(function (Monitoring $barisMonitoring) use (&$jumlahDihapus) {
                if (! $barisMonitoring->sudahTerisi()) {
                    $barisMonitoring->delete();
                    $jumlahDihapus++;
                }
            });

        return $jumlahDihapus;
    }


    private function ambilDaftarIndikator(User $pemilik, string $level): Collection
    {
        return match ($level) {
            Monitoring::LEVEL_MANAGER => IndikatorProgram::with(self::RELASI_INDIKATOR_PROGRAM_KE_TAHUN)
                ->get(),

            Monitoring::LEVEL_ASMEN => IndikatorKegiatan::with('kegiatan.indikatorProgram.' . self::RELASI_INDIKATOR_PROGRAM_KE_TAHUN)
                ->yangDitugaskanKeUnit((int) $pemilik->id_unit)
                ->get(),

            Monitoring::LEVEL_STAFF => IndikatorSubKegiatan::with(
                'subKegiatan.indikatorKegiatan.kegiatan.indikatorProgram.' . self::RELASI_INDIKATOR_PROGRAM_KE_TAHUN
            )
                ->whereHas(
                    'subKegiatan.indikatorKegiatan',
                    fn(Builder $queryIndikatorKegiatan) => $queryIndikatorKegiatan->yangDitugaskanKe((int) $pemilik->id_user)
                )
                ->get(),

            default => throw new \InvalidArgumentException("Level monitoring tidak dikenal: {$level}"),
        };
    }

    private function buatKunci(int|string $idPeriode, int|string $idIndikator): string
    {
        return $idPeriode . '-' . $idIndikator;
    }
}
