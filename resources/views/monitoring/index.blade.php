@extends('layouts.app')

@section('title')
    Monitoring | PSL Track
@endsection

@section('content')
    @if (session('success'))
        <script>
            alertify.success(@json(session('success')));
        </script>
    @endif

    @if (session('error'))
        <script>
            alertify.error(@json(session('error')));
        </script>
    @endif

    @php
        $parameterPeriodeAktif = [
            'id_tahun' => $tahunDipilih->id_tahun,
            'id_periode' => $semuaPeriode ? 'semua' : $periodeDipilih->id_periode,
        ];
        $levelStaffAktif = $levelAktif === 'staff';
        $tampilkanKolomPemilik = !$dapatMengisi;
        $jumlahKolomTabel = 6 + ($tampilkanKolomPemilik ? 1 : 0) + ($semuaPeriode ? 1 : 0);

        $judulKolomPerLevel = [
            'manager' => ['Program', 'Indikator Program'],
            'asmen' => ['Kegiatan', 'Indikator Kegiatan'],
            'staff' => ['Sub Kegiatan', 'Indikator Sub Kegiatan'],
        ];
        [$judulKolomKegiatan, $judulKolomIndikator] = $judulKolomPerLevel[$levelAktif];

        $tampilanStatus = [
            'notstarted' => ['label' => 'Belum Mulai', 'warna' => 'secondary'],
            'onprogress' => ['label' => 'Sedang Berlangsung', 'warna' => 'primary'],
            'done' => ['label' => 'Selesai', 'warna' => 'success'],
        ];
    @endphp

    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h3 class="mb-sm-0">Monitoring KPI –
                                {{ $semuaPeriode ? 'Semua Periode' : $periodeDipilih->nama_periode }}</h3>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item">KPI Tracker</li>
                                    <li class="breadcrumb-item active">Monitoring</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Tab per level. Tab selain milik sendiri hanya baca. --}}
                <ul class="nav nav-tabs mb-3">
                    @foreach ($daftarLevelTersedia as $levelTab)
                        <li class="nav-item">
                            <a class="nav-link {{ $levelTab === $levelAktif ? 'active' : '' }}"
                                href="{{ route('monitoring.index', array_merge($parameterPeriodeAktif, ['level' => $levelTab])) }}">
                                {{ $labelLevel[$levelTab] }}
                                @if ($levelTab !== $peranPengguna)
                                    <span class="badge bg-light text-muted ms-1">Hanya baca</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>

                <form method="GET" action="{{ route('monitoring.index') }}">
                    <input type="hidden" name="level" value="{{ $levelAktif }}">
                    <div class="card">
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label for="filterTahun" class="form-label">Tahun</label>
                                    <select id="filterTahun" name="id_tahun" class="form-select"
                                        onchange="this.form.submit()">
                                        @foreach ($daftarTahun as $tahun)
                                            <option value="{{ $tahun->id_tahun }}" @selected($tahun->id_tahun == $tahunDipilih->id_tahun)>
                                                {{ $tahun->tahun }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="id_periode" class="form-label">Periode</label>
                                    <select name="id_periode" id="id_periode" class="form-select"
                                        onchange="this.form.submit()">
                                        <option value="semua" class="fw-bold" @selected($semuaPeriode)>Semua periode
                                        </option>
                                        @foreach ($daftarPeriodePerJenis as $jenisPeriode => $daftarPeriode)
                                            <optgroup label="{{ ucfirst($jenisPeriode) }}">
                                                @foreach ($daftarPeriode as $periode)
                                                    <option value="{{ $periode->id_periode }}" @selected(!$semuaPeriode && $periode->id_periode === $periodeDipilih->id_periode)>
                                                        {{ $periode->nama_periode }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    @if ($levelStaffAktif)
                                        <label for="filterStatus" class="form-label">Status</label>
                                        <select id="filterStatus" name="status" class="form-select"
                                            onchange="this.form.submit()">
                                            <option value="">Semua status</option>
                                            <option value="notstarted" @selected($statusDipilih === 'notstarted')>Belum mulai</option>
                                            <option value="onprogress" @selected($statusDipilih === 'onprogress')>Sedang Berlangsung</option>
                                            <option value="done" @selected($statusDipilih === 'done')>Selesai</option>
                                        </select>
                                    @else
                                        <label for="filterIsian" class="form-label">Isian capaian</label>
                                        <select id="filterIsian" name="isian" class="form-select"
                                            onchange="this.form.submit()">
                                            <option value="">Semua</option>
                                            <option value="sudah" @selected($isianDipilih === 'sudah')>Sudah diisi</option>
                                            <option value="belum" @selected($isianDipilih === 'belum')>Belum diisi</option>
                                        </select>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </form>

                <div class="row">
                    @if ($levelStaffAktif)
                        @foreach ($tampilanStatus as $kodeStatus => $tampilan)
                            <div class="col-md-4">
                                <div class="card shadow-sm">
                                    <div class="card-body">
                                        <p class="text-muted mb-1">{{ $tampilan['label'] }}</p>
                                        <h4 class="mb-0">{{ $ringkasanStatus[$kodeStatus] ?? 0 }}</h4>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    @else
                        <div class="col-md-6">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <p class="text-muted mb-1">Sudah Diisi</p>
                                    <h4 class="mb-0">{{ $jumlahSudahDiisi }}</h4>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <p class="text-muted mb-1">Belum Diisi</p>
                                    <h4 class="mb-0">{{ $jumlahBelumDiisi }}</h4>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle">
                                <thead class="align-middle">
                                    <tr>
                                        @if ($semuaPeriode)
                                            <th class="text-center">Periode</th>
                                        @endif
                                        <th class="text-center w-25">{{ $judulKolomKegiatan }}</th>
                                        <th class="text-center w-25">{{ $judulKolomIndikator }}</th>
                                        @if ($tampilkanKolomPemilik)
                                            <th class="text-center">Pemilik</th>
                                        @endif
                                        <th class="text-center">Capaian</th>
                                        <th class="text-center">Target</th>
                                        <th class="text-center">Progress</th>
                                        <th class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($daftarMonitoring as $monitoring)
                                        @php
                                            $sudahDiisi = filled($monitoring->capaian);

                                            if ($levelAktif === 'staff') {
                                                $indikatorSubKegiatan = $monitoring->indikatorSubKegiatan;
                                                $teksKegiatan = $indikatorSubKegiatan->subKegiatan->judul_sub_kegiatan;
                                                $teksIndikator = $indikatorSubKegiatan->nama_indikator_sub_kegiatan;
                                                $teksTarget = $indikatorSubKegiatan->target_staff;
                                            } elseif ($levelAktif === 'asmen') {
                                                $indikatorKegiatan = $monitoring->indikatorKegiatan;
                                                $teksKegiatan = $indikatorKegiatan->kegiatan->nama_kegiatan;
                                                $teksIndikator = $indikatorKegiatan->nama_indikator_kegiatan;
                                                $teksTarget = $indikatorKegiatan->target_asmen;
                                            } else {
                                                $indikatorProgram = $monitoring->indikatorProgram;
                                                $teksKegiatan = $indikatorProgram->program->nama_program;
                                                $teksIndikator = $indikatorProgram->nama_indikator_program;
                                                $teksTarget = $indikatorProgram->target_manager;
                                            }
                                        @endphp
                                        <tr>
                                            @if ($semuaPeriode)
                                                <td class="text-center">{{ $monitoring->periode->nama_periode }}</td>
                                            @endif
                                            <td>{{ $teksKegiatan }}</td>
                                            <td>{{ $teksIndikator }}</td>
                                            @if ($tampilkanKolomPemilik)
                                                <td>{{ $monitoring->pemilik->nama ?? '-' }}</td>
                                            @endif
                                            <td>
                                                @if ($sudahDiisi)
                                                    @foreach (preg_split('/\r\n|\r|\n/', trim($monitoring->capaian)) as $poinCapaian)
                                                        <div>{{ $poinCapaian }}</div>
                                                    @endforeach
                                                @else
                                                    <span class="d-block text-center">-</span>
                                                @endif
                                            </td>
                                            <td class="text-center">{{ $teksTarget ?? '-' }}</td>
                                            <td>
                                                progress bar
                                            </td>
                                            <td class="align-middle">
                                                <div class="d-flex justify-content-center align-items-center gap-1">
                                                    <button type="button"
                                                        class="btn btn-sm btn-outline-secondary tombol-detail-monitoring"
                                                        data-url="{{ route('monitoring.show', $monitoring) }}"
                                                        data-bs-toggle="modal" data-bs-target="#modalDetailMonitoring">
                                                        Detail
                                                    </button>
                                                    @if ($dapatMengisi)
                                                        <a href="{{ route('monitoring.edit', $monitoring) }}"
                                                            class="btn btn-sm {{ $sudahDiisi ? 'btn-outline-primary' : 'btn-primary' }}">
                                                            {{ $sudahDiisi ? 'Ubah' : 'Isi' }}
                                                        </a>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ $jumlahKolomTabel }}" class="text-center text-muted">
                                                Belum terdapat indikator pada periode ini.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                            <div class="mt-4 mb-0">
                                {{ $daftarMonitoring->links() }}
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Modal Detail --}}
                <div class="modal fade" id="modalDetailMonitoring" tabindex="-1"
                    aria-labelledby="judulModalDetailMonitoring" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h4 class="modal-title" id="judulModalDetailMonitoring">Detail Monitoring</h4>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"
                                    aria-label="Tutup"></button>
                            </div>
                            <div class="modal-body">
                                <p id="pesanMemuatDetail" class="text-muted text-center mb-0">Memuat data...</p>

                                <div id="kontenDetailMonitoring" class="d-none">
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <p class="text-muted mb-1">Program</p>
                                            <h6 id="detailProgram"></h6>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <p class="text-muted mb-1">Indikator Program</p>
                                            <h6 id="detailIndikatorProgram"></h6>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <p class="text-muted mb-1">Target Manager</p>
                                            <h6 id="detailTargetManager"></h6>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <p class="text-muted mb-1">Aspek</p>
                                            <h6 id="detailAspek"></h6>
                                        </div>
                                    </div>

                                    <div id="blokKegiatan" class="d-none">
                                        <hr>
                                        <p class="text-muted mb-1">Kegiatan</p>
                                        <h6 id="detailNamaKegiatan"></h6>

                                        <p class="text-muted mb-1">Indikator Kegiatan</p>
                                        <h6 id="detailIndikatorKegiatan"></h6>

                                        <p class="text-muted mb-1">Target Asmen</p>
                                        <h6 id="detailTargetAsmen"></h6>
                                    </div>

                                    <div id="blokSubKegiatan" class="d-none">
                                        <hr>
                                        <p class="text-muted mb-1">Sub Kegiatan</p>
                                        <h6 id="detailJudulSubKegiatan"></h6>
                                        <div id="detailIsiSubKegiatan" class="mb-3"></div>

                                        <p class="text-muted mb-1">Indikator Sub Kegiatan</p>
                                        <h6 id="detailIndikatorSubKegiatan"></h6>

                                        <p class="text-muted mb-1">Target Staff</p>
                                        <h6 id="detailTargetStaff"></h6>
                                    </div>

                                    <hr>

                                    <p class="text-muted mb-1">Pemilik Capaian</p>
                                    <h6 id="detailPemilik"></h6>

                                    <div id="blokUpaya">
                                        <p class="text-muted mb-1">Upaya</p>
                                        <div id="detailUpaya" class="mb-3"></div>
                                    </div>

                                    <p class="text-muted mb-1">Capaian</p>
                                    <div id="detailCapaian" class="mb-3"></div>

                                    <div id="blokPelaporanStaff">
                                        <p class="text-muted mb-1">Identifikasi</p>
                                        <div id="detailIdentifikasi" class="mb-3"></div>

                                        <p class="text-muted mb-1">Keterangan</p>
                                        <div id="detailKeterangan" class="mb-3"></div>

                                        <p class="text-muted mb-1">File Pelaporan</p>
                                        <div id="detailDaftarFile" class="list-group"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer d-flex justify-content-between align-items-center">
                                <small class="text-muted" id="detailTerakhirDiubah"></small>
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modalDetailMonitoring = document.getElementById('modalDetailMonitoring');
            const pesanMemuatDetail = document.getElementById('pesanMemuatDetail');
            const kontenDetailMonitoring = document.getElementById('kontenDetailMonitoring');

            function isiTeks(idElemen, teks) {
                document.getElementById(idElemen).textContent = teks || '-';
            }

            // Satu baris pada teks = satu poin.
            function isiDaftarPoin(idElemen, teks) {
                const wadahPoin = document.getElementById(idElemen);
                wadahPoin.innerHTML = '';

                const daftarBaris = (teks || '')
                    .split(/\r?\n/)
                    .map(function(baris) {
                        return baris.trim();
                    })
                    .filter(function(baris) {
                        return baris !== '';
                    });

                if (daftarBaris.length === 0) {
                    wadahPoin.textContent = '-';
                    return;
                }

                daftarBaris.forEach(function(baris) {
                    const elemenBaris = document.createElement('div');
                    elemenBaris.textContent = baris;
                    wadahPoin.appendChild(elemenBaris);
                });
            }

            function isiDaftarFile(daftarFile) {
                const wadahFile = document.getElementById('detailDaftarFile');
                wadahFile.innerHTML = '';

                if (daftarFile.length === 0) {
                    const pesanKosong = document.createElement('div');
                    pesanKosong.className = 'list-group-item text-muted';
                    pesanKosong.textContent = 'Belum ada file pelaporan.';
                    wadahFile.appendChild(pesanKosong);
                    return;
                }

                daftarFile.forEach(function(file) {
                    const tautanFile = document.createElement('a');
                    tautanFile.href = file.url_file;
                    tautanFile.target = '_blank';
                    tautanFile.rel = 'noopener';
                    tautanFile.className = 'list-group-item list-group-item-action';
                    tautanFile.textContent = file.nama_file;
                    wadahFile.appendChild(tautanFile);
                });
            }

            modalDetailMonitoring.addEventListener('show.bs.modal', async function(event) {
                const urlDetailMonitoring = event.relatedTarget.dataset.url;
                kontenDetailMonitoring.classList.add('d-none');
                pesanMemuatDetail.classList.remove('d-none');
                pesanMemuatDetail.textContent = 'Memuat data...';
                document.getElementById('detailTerakhirDiubah').textContent = '';

                try {
                    const response = await fetch(urlDetailMonitoring, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                    });

                    if (!response.ok) {
                        throw new Error('Gagal memuat detail.');
                    }

                    const detailMonitoring = await response.json();
                    const levelStaff = detailMonitoring.level === 'staff';
                    const levelManager = detailMonitoring.level === 'manager';

                    document.getElementById('blokKegiatan').classList.toggle('d-none', levelManager);
                    document.getElementById('blokSubKegiatan').classList.toggle('d-none', !levelStaff);
                    document.getElementById('blokUpaya').classList.toggle('d-none', !levelStaff);
                    document.getElementById('blokPelaporanStaff').classList.toggle('d-none', !levelStaff);

                    isiTeks('detailProgram', detailMonitoring.program);
                    isiTeks('detailIndikatorProgram', detailMonitoring.indikator_program);
                    isiTeks('detailTargetManager', detailMonitoring.target_manager);
                    isiTeks('detailAspek', detailMonitoring.aspek);
                    isiTeks('detailNamaKegiatan', detailMonitoring.nama_kegiatan);
                    isiTeks('detailIndikatorKegiatan', detailMonitoring.indikator_kegiatan);
                    isiTeks('detailTargetAsmen', detailMonitoring.target_asmen);
                    isiTeks('detailJudulSubKegiatan', detailMonitoring.judul_sub_kegiatan);
                    isiDaftarPoin('detailIsiSubKegiatan', detailMonitoring.isi_sub_kegiatan);
                    isiTeks('detailIndikatorSubKegiatan', detailMonitoring.indikator_sub_kegiatan);
                    isiTeks('detailTargetStaff', detailMonitoring.target_staff);
                    isiTeks('detailPemilik', detailMonitoring.pemilik);
                    isiDaftarPoin('detailUpaya', detailMonitoring.upaya);
                    isiDaftarPoin('detailCapaian', detailMonitoring.capaian);
                    isiDaftarPoin('detailIdentifikasi', detailMonitoring.identifikasi);
                    isiDaftarPoin('detailKeterangan', detailMonitoring.keterangan);
                    isiDaftarFile(detailMonitoring.daftar_file);
                    document.getElementById('detailTerakhirDiubah').textContent =
                        detailMonitoring.terakhir_diubah || '';
                    pesanMemuatDetail.classList.add('d-none');
                    kontenDetailMonitoring.classList.remove('d-none');
                } catch (error) {
                    pesanMemuatDetail.textContent =
                        'Detail monitoring gagal dimuat. Silakan coba lagi.';
                }
            });
        });
    </script>
@endsection