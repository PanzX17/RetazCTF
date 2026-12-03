<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\LandingPartnerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TechnologyPartner extends Model
{
    /**
     * Nama tabel di database.
     *
     * @var string
     */
    protected $table = 'technology_partners';

    /**
     * Kunci primer UUID v4 non-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * Tipe kunci primer.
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
        'name',
        'badge_text',
        'title_tooltip',
        'icon_key',
        'custom_image_path',
        'sort_order',
        'is_active',
    ];

    /**
     * Tipe konversi native.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Scope untuk mitra yang aktif ditampilkan di landing page.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order', 'asc');
    }

    /**
     * Ambil markup SVG yang aman berdasarkan icon_key terdaftar.
     */
    public function getSafeSvgAttribute(): string
    {
        return LandingPartnerService::getPresetSvg($this->icon_key);
    }
}
