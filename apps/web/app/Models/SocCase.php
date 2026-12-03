<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocCase extends Model
{
    /**
     * Nama tabel di database (menghindari kata kunci PHP 'case').
     *
     * @var string
     */
    protected $table = 'cases';

    /**
     * Kunci primer menggunakan UUID v4 string non-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * Tipe data kunci primer.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * Atribut yang dapat diisi secara massal.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'case_number',
        'user_id',
        'type',
        'severity',
        'status',
        'title',
        'description',
        'evidence_metadata',
        'admin_notes',
        'resolved_by',
        'resolved_at',
    ];

    /**
     * Atribut yang harus dikonversi ke tipe native.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'evidence_metadata' => 'array',
        'resolved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Mahasiswa yang menjadi subjek kasus.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Administrator yang menyelesaikan atau memutuskan kasus.
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * Scope untuk kasus terbuka (open).
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    /**
     * Scope untuk kasus dalam investigasi.
     */
    public function scopeInvestigating(Builder $query): Builder
    {
        return $query->where('status', 'investigating');
    }

    /**
     * Scope untuk kasus selesai.
     */
    public function scopeResolved(Builder $query): Builder
    {
        return $query->where('status', 'resolved');
    }

    /**
     * Scope untuk kasus yang dijatuhi sanksi banned.
     */
    public function scopeBanned(Builder $query): Builder
    {
        return $query->where('status', 'banned');
    }
}
