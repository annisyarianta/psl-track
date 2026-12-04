<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Monitoring extends Model
{
    public const LEVEL_MANAGER = 'manager';
    public const LEVEL_ASMEN = 'asmen';
    public const LEVEL_STAFF = 'staff';

    protected $table = 'monitoring';

    protected $primaryKey = 'id_monitoring';

    public $timestamps = false;

    protected $fillable = [
        'id_user',
        'level',
        'id_periode',
        'id_indikator_program',
        'id_indikator_kegiatan',
        'id_indikator_sub_kegiatan',
        'upaya',
        'capaian',
        'keterangan',
        'identifikasi',
        'last_updated_by',
        'last_updated_at',
        'status',
    ];

    protected $casts = [
        'last_updated_at' => 'datetime',
    ];

    /**
     * User pemilik capaian. Berbeda dengan lastUpdatedBy, yang hanya mencatat
     * siapa yang terakhir mengubah baris ini.
     */
    public function pemilik()
    {
        return $this->belongsTo(
            User::class,
            'id_user',
            'id_user'
        );
    }

    public function periode()
    {
        return $this->belongsTo(
            Periode::class,
            'id_periode',
            'id_periode'
        );
    }

    /**
     * Hanya baris yang assign-nya masih berlaku. Baris milik user yang sudah dilepas dari
     * assign (unit untuk asmen, PIC staff untuk staff) tetap ada di database sebagai riwayat,
     * tetapi tidak ikut ditampilkan dan tidak bisa diubah. Level manager selalu berlaku.
     */
    public function scopeDenganAssignMasihBerlaku(Builder $query): Builder
    {
        return $query->where(function (Builder $semuaLevel) {
            $semuaLevel
                ->where('monitoring.level', self::LEVEL_MANAGER)
                ->orWhere(function (Builder $levelAsmen) {
                    $levelAsmen
                        ->where('monitoring.level', self::LEVEL_ASMEN)
                        ->whereExists(function ($subquery) {
                            $subquery->selectRaw('1')
                                ->from('indikator_kegiatan')
                                ->join('kegiatan', 'kegiatan.id_kegiatan', '=', 'indikator_kegiatan.id_kegiatan')
                                ->join('pic_unit', 'pic_unit.id_indikator_program', '=', 'kegiatan.id_indikator_program')
                                ->join('users', 'users.id_unit', '=', 'pic_unit.id_unit')
                                ->whereColumn('indikator_kegiatan.id_indikator_kegiatan', 'monitoring.id_indikator_kegiatan')
                                ->whereColumn('users.id_user', 'monitoring.id_user');
                        });
                })
                ->orWhere(function (Builder $levelStaff) {
                    $levelStaff
                        ->where('monitoring.level', self::LEVEL_STAFF)
                        ->whereExists(function ($subquery) {
                            $subquery->selectRaw('1')
                                ->from('indikator_sub_kegiatan')
                                ->join('sub_kegiatan', 'sub_kegiatan.id_sub_kegiatan', '=', 'indikator_sub_kegiatan.id_sub_kegiatan')
                                ->join('pic_staff', 'pic_staff.id_indikator_kegiatan', '=', 'sub_kegiatan.id_indikator_kegiatan')
                                ->whereColumn('indikator_sub_kegiatan.id_indikator_sub_kegiatan', 'monitoring.id_indikator_sub_kegiatan')
                                ->whereColumn('pic_staff.id_user', 'monitoring.id_user');
                        });
                });
        });
    }

    public function sudahTerisi(): bool
    {
        return ! in_array($this->status, [null, 'notstarted'], true)
            || filled($this->upaya)
            || filled($this->capaian)
            || filled($this->keterangan)
            || filled($this->identifikasi)
            || $this->files()->exists();
    }

    /**
     * Terisi hanya untuk baris level manager.
     */
    public function indikatorProgram()
    {
        return $this->belongsTo(
            IndikatorProgram::class,
            'id_indikator_program',
            'id_indikator_program'
        );
    }

    /**
     * Terisi hanya untuk baris level asmen.
     */
    public function indikatorKegiatan()
    {
        return $this->belongsTo(
            IndikatorKegiatan::class,
            'id_indikator_kegiatan',
            'id_indikator_kegiatan'
        );
    }

    /**
     * Terisi hanya untuk baris level staff.
     */
    public function indikatorSubKegiatan()
    {
        return $this->belongsTo(
            IndikatorSubKegiatan::class,
            'id_indikator_sub_kegiatan',
            'id_indikator_sub_kegiatan'
        );
    }

    public function lastUpdatedBy()
    {
        return $this->belongsTo(
            User::class,
            'last_updated_by',
            'id_user'
        );
    }

    public function files()
    {
        return $this->hasMany(
            FilePelaporan::class,
            'id_monitoring',
            'id_monitoring'
        );
    }
}