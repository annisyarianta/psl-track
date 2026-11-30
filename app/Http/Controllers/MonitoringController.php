<?php

namespace App\Http\Controllers;

use App\Models\FilePelaporan;
use App\Models\IndikatorSubKegiatan;
use App\Models\Monitoring;
use App\Models\Periode;
use App\Models\Tahun;
use App\Models\User;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MonitoringController extends Controller
{
    private const RELASI_KE_PIC_STAFF = 'subKegiatan.indikatorKegiatan.picStaff';
    private const RELASI_KE_PIC_UNIT = 'subKegiatan.indikatorKegiatan.kegiatan.indikatorProgram.picUnit';
    private const DAFTAR_STATUS = ['notstarted', 'onprogress', 'done'];
    private const NILAI_SEMUA_PERIODE = 'semua';
    private const URUTAN_JENIS_PERIODE_SQL = "FIELD(periode.jenis_periode, 'bulanan', 'triwulan', 'semester', 'tahunan')";

    public function index(Request $request)
    {
        $pengguna = $request->user();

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

        $daftarIdPeriodeDipilih = $semuaPeriode
            ? $daftarPeriode->pluck('id_periode')->all()
            : [$periodeDipilih->id_periode];

        $statusDipilih = in_array($request->input('status'), self::DAFTAR_STATUS, true)
            ? $request->input('status')
            : null;

        $queryMonitoring = Monitoring::whereIn('monitoring.id_periode', $daftarIdPeriodeDipilih)
            ->whereHas('indikatorSubKegiatan', function (Builder $queryIndikator) use ($pengguna) {
                $this->batasiSesuaiPeran($queryIndikator, $pengguna);
            });

        $jumlahPerStatus = (clone $queryMonitoring)
            ->selectRaw('monitoring.status, COUNT(*) as jumlah')
            ->groupBy('monitoring.status')
            ->pluck('jumlah', 'status');

        $ringkasanStatus = [
            'notstarted' => $jumlahPerStatus['notstarted'] ?? 0,
            'onprogress' => $jumlahPerStatus['onprogress'] ?? 0,
            'done' => $jumlahPerStatus['done'] ?? 0,
        ];

        if ($statusDipilih !== null) {
            $queryMonitoring->where('monitoring.status', $statusDipilih);
        }

        $daftarMonitoring = $queryMonitoring
            ->join('periode', 'periode.id_periode', '=', 'monitoring.id_periode')
            ->select('monitoring.*')
            ->with([
                'periode',
                'indikatorSubKegiatan.subKegiatan.indikatorKegiatan.kegiatan',
                'lastUpdatedBy',
            ])
            ->orderByRaw(self::URUTAN_JENIS_PERIODE_SQL)
            ->orderBy('periode.urutan_periode')
            ->orderBy('monitoring.id_monitoring')
            ->paginate(10)
            ->withQueryString();

        $dapatMengisi = $pengguna->role !== 'manager';

        return view('monitoring.index', compact(
            'daftarTahun',
            'tahunDipilih',
            'daftarPeriodePerJenis',
            'semuaPeriode',
            'periodeDipilih',
            'statusDipilih',
            'ringkasanStatus',
            'daftarMonitoring',
            'dapatMengisi',
        ));
    }

    public function show(Request $request, Monitoring $monitoring)
    {
        $this->pastikanDapatMengakses($request->user(), $monitoring);

        $monitoring->load([
            'files',
            'lastUpdatedBy',
            'indikatorSubKegiatan.subKegiatan.indikatorKegiatan.kegiatan.indikatorProgram.program',
        ]);

        $indikatorSubKegiatan = $monitoring->indikatorSubKegiatan;
        $subKegiatan = $indikatorSubKegiatan->subKegiatan;
        $indikatorProgram = $subKegiatan->indikatorKegiatan->kegiatan->indikatorProgram;

        return response()->json([
            'program' => $indikatorProgram->program->nama_program,
            'indikator_program' => $indikatorProgram->nama_indikator_program,
            'target_manager' => $indikatorProgram->target_manager,
            'aspek' => ucfirst((string) $indikatorProgram->aspek),
            'judul_sub_kegiatan' => $subKegiatan->judul_sub_kegiatan,
            'isi_sub_kegiatan' => $subKegiatan->isi_sub_kegiatan,
            'indikator_sub_kegiatan' => $indikatorSubKegiatan->nama_indikator_sub_kegiatan,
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

        $dataTervalidasi = $request->validate([
            'upaya' => ['required', 'string', 'max:255'],
            'capaian' => ['required', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'identifikasi' => ['nullable', 'string', 'max:255'],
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

        $periode = $monitoring->periode;

        return redirect()
            ->route('monitoring.index', [
                'id_tahun' => $periode->id_tahun,
                'id_periode' => $periode->id_periode,
            ])
            ->with('success', 'Monitoring berhasil disimpan.');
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

    /**
     * Staff: indikator yang di-assign kepadanya. Asmen: indikator pada unitnya. Manager: semua.
     */
    private function batasiSesuaiPeran(Builder $queryIndikator, User $pengguna): Builder
    {
        if ($pengguna->role === 'staff') {
            $queryIndikator->whereHas(self::RELASI_KE_PIC_STAFF, function (Builder $queryPicStaff) use ($pengguna) {
                $queryPicStaff->where('id_user', $pengguna->id_user);
            });
        } elseif ($pengguna->role === 'asmen') {
            $queryIndikator->whereHas(self::RELASI_KE_PIC_UNIT, function (Builder $queryPicUnit) use ($pengguna) {
                $queryPicUnit->where('id_unit', $pengguna->id_unit);
            });
        }

        return $queryIndikator;
    }

    private function pastikanDapatMengakses(User $pengguna, Monitoring $monitoring): void
    {
        $dapatMengakses = $this->batasiSesuaiPeran(IndikatorSubKegiatan::query(), $pengguna)
            ->where('id_indikator_sub_kegiatan', $monitoring->id_indikator_sub_kegiatan)
            ->exists();

        abort_unless($dapatMengakses, 403);
    }

    private function pastikanDapatMengisi(User $pengguna, Monitoring $monitoring): void
    {
        abort_if($pengguna->role === 'manager', 403);

        $this->pastikanDapatMengakses($pengguna, $monitoring);
    }

    private function siapkanDataForm(Monitoring $monitoring): array
    {
        $monitoring->load([
            'files',
            'lastUpdatedBy',
            'periode',
            'indikatorSubKegiatan.subKegiatan.indikatorKegiatan.kegiatan',
            'indikatorSubKegiatan.subKegiatan.indikatorKegiatan.picStaff',
            'indikatorSubKegiatan.subKegiatan.indikatorKegiatan.kegiatan.indikatorProgram.picUnit',
        ]);

        $periode = $monitoring->periode;

        $indikatorKegiatan = $monitoring->indikatorSubKegiatan->subKegiatan->indikatorKegiatan;
        $indikatorProgram = $indikatorKegiatan->kegiatan->indikatorProgram;

        $daftarNamaPicStaff = User::whereIn('id_user', $indikatorKegiatan->picStaff->pluck('id_user'))
            ->pluck('nama');

        $daftarNamaPicUnit = Unit::whereIn('id_unit', $indikatorProgram->picUnit->pluck('id_unit'))
            ->pluck('nama_unit');

        return [
            'monitoring' => $monitoring,
            'indikatorSubKegiatan' => $monitoring->indikatorSubKegiatan,
            'periode' => $periode,
            'tahunPeriode' => Tahun::findOrFail($periode->id_tahun),
            'daftarNamaPicStaff' => $daftarNamaPicStaff,
            'daftarNamaPicUnit' => $daftarNamaPicUnit,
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
