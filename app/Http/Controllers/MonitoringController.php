<?php

namespace App\Http\Controllers;

use App\Models\FilePelaporan;
use App\Models\Monitoring;
use App\Models\Periode;
use App\Models\Tahun;
use App\Models\Unit;
use App\Models\User;
use App\Services\PenyelarasMonitoring;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MonitoringController extends Controller
{
    private const RELASI_KE_PIC_UNIT = 'subKegiatan.indikatorKegiatan.kegiatan.indikatorProgram.picUnit';
    private const DAFTAR_STATUS = ['notstarted', 'onprogress', 'done'];
    private const DAFTAR_ISIAN = ['sudah', 'belum'];
    private const NILAI_SEMUA_PERIODE = 'semua';
    private const URUTAN_JENIS_PERIODE_SQL = "FIELD(periode.jenis_periode, 'bulanan', 'triwulan', 'semester', 'tahunan')";
    private const LABEL_LEVEL = [
        Monitoring::LEVEL_MANAGER => 'Manager',
        Monitoring::LEVEL_ASMEN => 'Asmen',
        Monitoring::LEVEL_STAFF => 'Staff',
    ];

    public function index(Request $request, PenyelarasMonitoring $penyelarasMonitoring)
    {
        $pengguna = $request->user();

        $daftarLevelTersedia = $this->tentukanLevelTersedia($pengguna);
        $levelAktif = $this->tentukanLevelAktif($request, $pengguna, $daftarLevelTersedia);

        $dapatMengisi = $pengguna->role === $levelAktif;

        $daftarTahun = Tahun::where('tahun', '<=', now()->year)
            ->orderByDesc('tahun')
            ->get();

        $tahunDipilih = $daftarTahun->firstWhere('id_tahun', $request->input('id_tahun'))
            ?? $daftarTahun->firstWhere('tahun', now()->year)
            ?? $daftarTahun->first();

        abort_if(! $tahunDipilih, 404, 'Data tahun belum tersedia.');

        $daftarPeriode = Periode::where('id_tahun', $tahunDipilih->id_tahun)
            ->orderByRaw(self::URUTAN_JENIS_PERIODE_SQL)
            ->orderBy('urutan_periode')
            ->get();

        $daftarPeriodePerJenis = $daftarPeriode->groupBy('jenis_periode');

        $semuaPeriode = $request->input('id_periode') === self::NILAI_SEMUA_PERIODE;

        $periodeDipilih = $semuaPeriode
            ? null
            : $this->tentukanPeriodeDipilih($request, $tahunDipilih, $daftarPeriode);

        abort_if(! $semuaPeriode && ! $periodeDipilih, 404, 'Periode belum tersedia untuk tahun ini.');

        $daftarPeriodeDitampilkan = $semuaPeriode ? $daftarPeriode : collect([$periodeDipilih]);
        $daftarIdPeriodeDipilih = $daftarPeriodeDitampilkan->pluck('id_periode')->all();


        foreach ($this->ambilDaftarPemilik($pengguna, $levelAktif) as $pemilik) {
            $penyelarasMonitoring->sediakanBaris($pemilik, $levelAktif, $daftarPeriodeDitampilkan);
        }

        $statusDipilih = $levelAktif === Monitoring::LEVEL_STAFF
            && in_array($request->input('status'), self::DAFTAR_STATUS, true)
            ? $request->input('status')
            : null;

        $isianDipilih = $levelAktif !== Monitoring::LEVEL_STAFF
            && in_array($request->input('isian'), self::DAFTAR_ISIAN, true)
            ? $request->input('isian')
            : null;

        $queryMonitoring = $this->bangunQueryMonitoring($pengguna, $levelAktif)
            ->whereIn('monitoring.id_periode', $daftarIdPeriodeDipilih);

        $ringkasanStatus = [];
        $jumlahSudahDiisi = 0;
        $jumlahBelumDiisi = 0;

        if ($levelAktif === Monitoring::LEVEL_STAFF) {
            $jumlahPerStatus = (clone $queryMonitoring)
                ->selectRaw('monitoring.status, COUNT(*) as jumlah')
                ->groupBy('monitoring.status')
                ->pluck('jumlah', 'status');

            $ringkasanStatus = [
                'notstarted' => $jumlahPerStatus['notstarted'] ?? 0,
                'onprogress' => $jumlahPerStatus['onprogress'] ?? 0,
                'done' => $jumlahPerStatus['done'] ?? 0,
            ];
        } else {
            $jumlahSeluruhnya = (clone $queryMonitoring)->count();
            $jumlahSudahDiisi = $this->batasiCapaianTerisi(clone $queryMonitoring)->count();
            $jumlahBelumDiisi = $jumlahSeluruhnya - $jumlahSudahDiisi;
        }

        if ($statusDipilih !== null) {
            $queryMonitoring->where('monitoring.status', $statusDipilih);
        }

        if ($isianDipilih === 'sudah') {
            $this->batasiCapaianTerisi($queryMonitoring);
        } elseif ($isianDipilih === 'belum') {
            $queryMonitoring->where(function (Builder $queryCapaianKosong) {
                $queryCapaianKosong->whereNull('monitoring.capaian')
                    ->orWhere('monitoring.capaian', '');
            });
        }

        $daftarMonitoring = $queryMonitoring
            ->join('periode', 'periode.id_periode', '=', 'monitoring.id_periode')
            ->select('monitoring.*')
            ->with(array_merge(
                ['periode', 'lastUpdatedBy', 'pemilik'],
                $this->tentukanRelasiDimuat($levelAktif)
            ))
            ->orderByRaw(self::URUTAN_JENIS_PERIODE_SQL)
            ->orderBy('periode.urutan_periode')
            ->orderBy('monitoring.id_monitoring')
            ->paginate(10)
            ->withQueryString();

        $labelLevel = self::LABEL_LEVEL;
        $peranPengguna = $pengguna->role;

        return view('monitoring.index', compact(
            'daftarLevelTersedia',
            'levelAktif',
            'labelLevel',
            'peranPengguna',
            'daftarTahun',
            'tahunDipilih',
            'daftarPeriodePerJenis',
            'semuaPeriode',
            'periodeDipilih',
            'statusDipilih',
            'isianDipilih',
            'ringkasanStatus',
            'jumlahSudahDiisi',
            'jumlahBelumDiisi',
            'daftarMonitoring',
            'dapatMengisi',
        ));
    }

    public function show(Request $request, Monitoring $monitoring)
    {
        $this->pastikanDapatMengakses($request->user(), $monitoring);

        $monitoring->load(['files', 'lastUpdatedBy', 'pemilik']);

        $konteks = $this->ambilKonteksIndikator($monitoring);
        $indikatorProgram = $konteks['indikatorProgram'];
        $indikatorKegiatan = $konteks['indikatorKegiatan'];
        $indikatorSubKegiatan = $konteks['indikatorSubKegiatan'];

        return response()->json([
            'level' => $monitoring->level,
            'pemilik' => $monitoring->pemilik->nama ?? '-',
            'program' => $indikatorProgram->program->nama_program,
            'indikator_program' => $indikatorProgram->nama_indikator_program,
            'target_manager' => $indikatorProgram->target_manager,
            'aspek' => ucfirst((string) $indikatorProgram->aspek),
            'nama_kegiatan' => $indikatorKegiatan?->kegiatan->nama_kegiatan,
            'indikator_kegiatan' => $indikatorKegiatan?->nama_indikator_kegiatan,
            'target_asmen' => $indikatorKegiatan?->target_asmen,
            'judul_sub_kegiatan' => $indikatorSubKegiatan?->subKegiatan->judul_sub_kegiatan,
            'isi_sub_kegiatan' => $indikatorSubKegiatan?->subKegiatan->isi_sub_kegiatan,
            'indikator_sub_kegiatan' => $indikatorSubKegiatan?->nama_indikator_sub_kegiatan,
            'target_staff' => $indikatorSubKegiatan?->target_staff,
            'upaya' => $monitoring->upaya,
            'capaian' => $monitoring->capaian,
            'identifikasi' => $monitoring->identifikasi,
            'keterangan' => $monitoring->keterangan,
            'terakhir_diubah' => filled($monitoring->capaian) && $monitoring->last_updated_at
                ? 'Terakhir diubah '
                . Carbon::parse($monitoring->last_updated_at)->locale('id')->translatedFormat('d M Y')
                . ' oleh ' . ($monitoring->lastUpdatedBy->nama ?? '-')
                : '',
            'daftar_file' => $monitoring->files->map(fn(FilePelaporan $filePelaporan) => [
                'nama_file' => $filePelaporan->nama_file,
                'url_file' => asset('storage/' . $filePelaporan->path_file),
            ])->values(),
        ]);
    }

    public function edit(Request $request, Monitoring $monitoring)
    {
        $this->pastikanDapatMengisi($request->user(), $monitoring);

        return view('monitoring.form', $this->siapkanDataForm($monitoring));
    }

    public function update(Request $request, Monitoring $monitoring)
    {
        $pengguna = $request->user();

        $this->pastikanDapatMengisi($pengguna, $monitoring);

        if ($monitoring->level === Monitoring::LEVEL_STAFF) {
            $this->simpanMonitoringStaff($request, $monitoring, $pengguna);
        } else {
            $this->simpanCapaianManagerAtauAsmen($request, $monitoring, $pengguna);
        }

        $periode = $monitoring->periode;

        return redirect()
            ->route('monitoring.index', [
                'level' => $monitoring->level,
                'id_tahun' => $periode->id_tahun,
                'id_periode' => $periode->id_periode,
            ])
            ->with('success', 'Monitoring berhasil disimpan.');
    }

    private function simpanMonitoringStaff(Request $request, Monitoring $monitoring, User $pengguna): void
    {
        $dataTervalidasi = $request->validate([
            'upaya' => ['required', 'string', 'max:16000'],
            'capaian' => ['required', 'string', 'max:16000'],
            'keterangan' => ['nullable', 'string', 'max:16000'],
            'identifikasi' => ['nullable', 'string', 'max:16000'],
            'status' => ['required', 'in:notstarted,onprogress,done'],
            'file_pelaporan' => ['nullable', 'array'],
            'file_pelaporan.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png'],
            'hapus_file' => ['nullable', 'array'],
            'hapus_file.*' => ['integer'],
        ]);

        DB::transaction(function () use ($request, $monitoring, $pengguna, $dataTervalidasi) {
            $monitoring->update([
                'upaya' => $dataTervalidasi['upaya'],
                'capaian' => $dataTervalidasi['capaian'],
                'keterangan' => $dataTervalidasi['keterangan'] ?? null,
                'identifikasi' => $dataTervalidasi['identifikasi'] ?? null,
                'status' => $dataTervalidasi['status'],
                'last_updated_by' => $pengguna->id_user,
                'last_updated_at' => now(),
            ]);

            $this->hapusFilePelaporanTerpilih($monitoring, $request->input('hapus_file', []));

            foreach ($request->file('file_pelaporan', []) as $berkasUnggahan) {
                FilePelaporan::create([
                    'id_monitoring' => $monitoring->id_monitoring,
                    'nama_file' => $berkasUnggahan->getClientOriginalName(),
                    'path_file' => $berkasUnggahan->store('file-pelaporan/' . $monitoring->id_monitoring, 'public'),
                    'uploaded_by' => $pengguna->id_user,
                    'uploaded_at' => now(),
                ]);
            }
        });
    }

    private function simpanCapaianManagerAtauAsmen(Request $request, Monitoring $monitoring, User $pengguna): void
    {
        $dataTervalidasi = $request->validate([
            'capaian' => ['required', 'string', 'max:16000'],
        ]);

        $monitoring->update([
            'capaian' => $dataTervalidasi['capaian'],
            'last_updated_by' => $pengguna->id_user,
            'last_updated_at' => now(),
        ]);
    }


    private function tentukanLevelTersedia(User $pengguna): array
    {
        return match ($pengguna->role) {
            'staff' => [Monitoring::LEVEL_STAFF],
            'asmen' => [Monitoring::LEVEL_ASMEN, Monitoring::LEVEL_STAFF],
            default => [Monitoring::LEVEL_MANAGER, Monitoring::LEVEL_ASMEN, Monitoring::LEVEL_STAFF],
        };
    }

    private function tentukanLevelAktif(Request $request, User $pengguna, array $daftarLevelTersedia): string
    {
        $levelDariRequest = $request->input('level');

        if (in_array($levelDariRequest, $daftarLevelTersedia, true)) {
            return $levelDariRequest;
        }

        return in_array($pengguna->role, $daftarLevelTersedia, true)
            ? $pengguna->role
            : $daftarLevelTersedia[0];
    }

    private function ambilDaftarPemilik(User $pengguna, string $level): Collection
    {
        if ($pengguna->role === $level) {
            return collect([$pengguna]);
        }

        $queryPemilik = User::where('role', $level);

        if ($pengguna->role === 'asmen') {
            $queryPemilik->where('id_unit', $pengguna->id_unit);
        }

        return $queryPemilik->get();
    }

    private function tentukanPeriodeDipilih(Request $request, Tahun $tahunDipilih, Collection $daftarPeriode): ?Periode
    {
        $periodeDariRequest = $request->filled('id_periode')
            ? Periode::find($request->input('id_periode'))
            : null;

        if ($periodeDariRequest) {
            $periodeSetara = $daftarPeriode->first(
                fn(Periode $periode) => $periode->jenis_periode === $periodeDariRequest->jenis_periode
                    && $periode->urutan_periode === $periodeDariRequest->urutan_periode
            );

            if ($periodeSetara) {
                return $periodeSetara;
            }
        }

        $daftarPeriodeTriwulan = $daftarPeriode->where('jenis_periode', 'triwulan');

        return ($tahunDipilih->tahun == now()->year
            ? $daftarPeriodeTriwulan->firstWhere('urutan_periode', now()->quarter)
            : $daftarPeriodeTriwulan->last())
            ?? $daftarPeriode->first();
    }


    private function bangunQueryMonitoring(User $pengguna, string $level): Builder
    {
        abort_unless(in_array($level, $this->tentukanLevelTersedia($pengguna), true), 403);

        $queryMonitoring = Monitoring::where('monitoring.level', $level)
            ->denganAssignMasihBerlaku();

        if ($pengguna->role === $level) {
            $queryMonitoring->where('monitoring.id_user', $pengguna->id_user);
        } elseif ($pengguna->role === 'asmen') {
            $queryMonitoring->whereHas('indikatorSubKegiatan', function (Builder $queryIndikatorSubKegiatan) use ($pengguna) {
                $this->batasiKeUnitPengguna($queryIndikatorSubKegiatan, $pengguna);
            });
        }

        return $queryMonitoring;
    }

    private function batasiKeUnitPengguna(Builder $queryIndikatorSubKegiatan, User $pengguna): Builder
    {
        return $queryIndikatorSubKegiatan->whereHas(
            self::RELASI_KE_PIC_UNIT,
            fn(Builder $queryPicUnit) => $queryPicUnit->where('id_unit', $pengguna->id_unit)
        );
    }

    private function batasiCapaianTerisi(Builder $queryMonitoring): Builder
    {
        return $queryMonitoring
            ->whereNotNull('monitoring.capaian')
            ->where('monitoring.capaian', '!=', '');
    }

    private function tentukanRelasiDimuat(string $level): array
    {
        return match ($level) {
            Monitoring::LEVEL_MANAGER => ['indikatorProgram.program'],
            Monitoring::LEVEL_ASMEN => ['indikatorKegiatan.kegiatan'],
            default => ['indikatorSubKegiatan.subKegiatan.indikatorKegiatan.kegiatan'],
        };
    }


    private function ambilKonteksIndikator(Monitoring $monitoring): array
    {
        $indikatorKegiatan = null;
        $indikatorSubKegiatan = null;

        if ($monitoring->level === Monitoring::LEVEL_STAFF) {
            $monitoring->load('indikatorSubKegiatan.subKegiatan.indikatorKegiatan.kegiatan.indikatorProgram.program');

            $indikatorSubKegiatan = $monitoring->indikatorSubKegiatan;
            $indikatorKegiatan = $indikatorSubKegiatan->subKegiatan->indikatorKegiatan;
            $indikatorProgram = $indikatorKegiatan->kegiatan->indikatorProgram;
        } elseif ($monitoring->level === Monitoring::LEVEL_ASMEN) {
            $monitoring->load('indikatorKegiatan.kegiatan.indikatorProgram.program');

            $indikatorKegiatan = $monitoring->indikatorKegiatan;
            $indikatorProgram = $indikatorKegiatan->kegiatan->indikatorProgram;
        } else {
            $monitoring->load('indikatorProgram.program');

            $indikatorProgram = $monitoring->indikatorProgram;
        }

        return compact('indikatorProgram', 'indikatorKegiatan', 'indikatorSubKegiatan');
    }

    private function pastikanDapatMengakses(User $pengguna, Monitoring $monitoring): void
    {
        $dapatMengakses = $this->bangunQueryMonitoring($pengguna, $monitoring->level)
            ->where('monitoring.id_monitoring', $monitoring->id_monitoring)
            ->exists();

        abort_unless($dapatMengakses, 403);
    }


    private function pastikanDapatMengisi(User $pengguna, Monitoring $monitoring): void
    {
        abort_unless((int) $monitoring->id_user === (int) $pengguna->id_user, 403);

        $this->pastikanDapatMengakses($pengguna, $monitoring);
    }

    private function siapkanDataForm(Monitoring $monitoring): array
    {
        $monitoring->load(['files', 'lastUpdatedBy', 'periode']);

        $konteks = $this->ambilKonteksIndikator($monitoring);
        $indikatorProgram = $konteks['indikatorProgram'];
        $indikatorKegiatan = $konteks['indikatorKegiatan'];
        $indikatorSubKegiatan = $konteks['indikatorSubKegiatan'];

        $periode = $monitoring->periode;
        $tahunPeriode = Tahun::findOrFail($periode->id_tahun);

        $namaPeriode = $periode->nama_periode . ' · ' . $tahunPeriode->tahun;

        $daftarNamaPicUnit = Unit::whereIn('id_unit', $indikatorProgram->picUnit->pluck('id_unit'))
            ->pluck('nama_unit');
        $teksUnit = $daftarNamaPicUnit->isNotEmpty() ? $daftarNamaPicUnit->implode(', ') : '-';

        if ($monitoring->level === Monitoring::LEVEL_STAFF) {
            $daftarNamaPicStaff = User::whereIn('id_user', $indikatorKegiatan->picStaff->pluck('id_user'))
                ->pluck('nama');

            $daftarInformasiIndikator = [
                ['label' => 'Sub Kegiatan', 'nilai' => $indikatorSubKegiatan->subKegiatan->judul_sub_kegiatan, 'kelas' => 'col-md-4'],
                ['label' => 'Indikator Sub Kegiatan', 'nilai' => $indikatorSubKegiatan->nama_indikator_sub_kegiatan, 'kelas' => 'col-md-4'],
                ['label' => 'Periode', 'nilai' => $namaPeriode, 'kelas' => 'col-md-2'],
                ['label' => 'Target', 'nilai' => $indikatorSubKegiatan->target_staff ?? '-', 'kelas' => 'col-md-2'],
                ['label' => 'Unit', 'nilai' => $teksUnit, 'kelas' => 'col-md-6 mt-3'],
                ['label' => 'PIC', 'nilai' => $daftarNamaPicStaff->isNotEmpty() ? $daftarNamaPicStaff->implode(', ') : '-', 'kelas' => 'col-md-6 mt-3'],
            ];
        } elseif ($monitoring->level === Monitoring::LEVEL_ASMEN) {
            $daftarInformasiIndikator = [
                ['label' => 'Kegiatan', 'nilai' => $indikatorKegiatan->kegiatan->nama_kegiatan, 'kelas' => 'col-md-4'],
                ['label' => 'Indikator Kegiatan', 'nilai' => $indikatorKegiatan->nama_indikator_kegiatan, 'kelas' => 'col-md-4'],
                ['label' => 'Periode', 'nilai' => $namaPeriode, 'kelas' => 'col-md-2'],
                ['label' => 'Target', 'nilai' => $indikatorKegiatan->target_asmen ?? '-', 'kelas' => 'col-md-2'],
                ['label' => 'Unit', 'nilai' => $teksUnit, 'kelas' => 'col-md-12 mt-3'],
            ];
        } else {
            $daftarInformasiIndikator = [
                ['label' => 'Program', 'nilai' => $indikatorProgram->program->nama_program, 'kelas' => 'col-md-4'],
                ['label' => 'Indikator Program', 'nilai' => $indikatorProgram->nama_indikator_program, 'kelas' => 'col-md-4'],
                ['label' => 'Periode', 'nilai' => $namaPeriode, 'kelas' => 'col-md-2'],
                ['label' => 'Target', 'nilai' => $indikatorProgram->target_manager ?? '-', 'kelas' => 'col-md-2'],
                ['label' => 'Aspek', 'nilai' => ucfirst((string) $indikatorProgram->aspek), 'kelas' => 'col-md-6 mt-3'],
                ['label' => 'Unit', 'nilai' => $teksUnit, 'kelas' => 'col-md-6 mt-3'],
            ];
        }

        return [
            'monitoring' => $monitoring,
            'periode' => $periode,
            'daftarInformasiIndikator' => $daftarInformasiIndikator,
        ];
    }

    private function hapusFilePelaporanTerpilih(Monitoring $monitoring, array $daftarIdFile): void
    {
        if ($daftarIdFile === []) {
            return;
        }

        FilePelaporan::where('id_monitoring', $monitoring->id_monitoring)
            ->whereIn('id_file', $daftarIdFile)
            ->get()
            ->each(function (FilePelaporan $filePelaporan) {
                Storage::disk('public')->delete($filePelaporan->path_file);
                $filePelaporan->delete();
            });
    }
}
