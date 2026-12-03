<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TechnologyPartner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LandingPartnerService
{
    public const DEFAULT_SECTION = [
        'badge' => 'Standar & Fondasi Teknologi',
        'title' => 'Diadopsi Berdasarkan Standar Keamanan & Teknologi Dunia',
        'subtitle' => 'Mengintegrasikan taksonomi celah internasional OWASP & NIST, panduan regulasi siber nasional, serta teknologi isolasi bilik Google gVisor dan Docker.',
    ];

    /**
     * Pustaka Ikon SVG Terkurasi dan Terverifikasi Bebas Script (Safe SVG Library).
     * Mencegah Stored XSS akibat pengunggahan berkas SVG mentah sembarangan.
     *
     * @return array<string, array{name: string, svg: string}>
     */
    public static function getPresetLibrary(): array
    {
        return [
            'owasp' => [
                'name' => 'OWASP (Perisai Standar Keamanan)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>',
            ],
            'gvisor' => [
                'name' => 'Google gVisor (Sandbox Hexagon)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
            ],
            'docker' => [
                'name' => 'Docker (Paus Kontainer OCI)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0; fill: currentColor;" aria-hidden="true"><path d="M13.983 11.078h2.119a.186.186 0 00.186-.185V9.006a.186.186 0 00-.186-.186h-2.119a.186.186 0 00-.185.185v1.888c0 .102.083.185.185.185m-2.954-5.43h2.118a.186.186 0 00.186-.186V3.574a.186.186 0 00-.186-.185h-2.118a.185.185 0 00-.185.185v1.888c0 .102.082.185.185.185m0 2.716h2.118a.187.187 0 00.186-.186V6.29a.186.186 0 00-.186-.185h-2.118a.185.185 0 00-.185.185v1.887c0 .102.082.186.185.186m-2.93 0h2.12a.186.186 0 00.184-.186V6.29a.185.185 0 00-.185-.185H8.1a.185.185 0 00-.185.185v1.887c0 .102.083.186.185.186m-2.964 0h2.119a.186.186 0 00.185-.186V6.29a.185.185 0 00-.185-.185H5.136a.186.186 0 00-.186.185v1.887c0 .102.084.186.186.186m5.893 2.715h2.119a.186.186 0 00.186-.185V9.006a.186.186 0 00-.186-.186h-2.119a.186.186 0 00-.185.185v1.888c0 .102.082.185.185.185m-2.93 0h2.12a.185.185 0 00.184-.185V9.006a.185.185 0 00-.184-.186H8.1a.185.185 0 00-.185.185v1.888c0 .102.083.185.185.185m-2.964 0h2.119a.185.185 0 00.185-.185V9.006a.185.185 0 00-.185-.186H5.136a.186.186 0 00-.186.185v1.888c0 .102.084.185.186.185m-2.928 0h2.119a.185.185 0 00.185-.185V9.006a.185.185 0 00-.185-.186H2.208a.186.186 0 00-.186.185v1.888c0 .102.084.185.186.185m21.758 1.48c-.524-.374-1.397-.568-2.585-.568-.316 0-.64.015-.97.045-.262-1.745-1.428-2.684-2.855-2.684-.509 0-.96.12-1.339.356-.37-.775-1.042-1.288-1.932-1.288h-12.7c-.504 0-.913.409-.913.914v5.304c0 2.476 1.134 4.093 3.372 4.808 1.344.43 2.91.503 4.654.503 5.498 0 9.878-1.729 11.23-6.52.285-.067.755-.13 1.144-.13.565 0 1.096.126 1.47.375.316.21.493.479.528.802.052.483-.243 1.05-.853 1.637l.685.733c.875-.84 1.31-1.72 1.236-2.502-.072-.75-.494-1.36-1.202-1.785"/></svg>',
            ],
            'bssn' => [
                'name' => 'BSSN RI (Sandi Negara)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="18" height="18" x="3" y="3" rx="3"/><path d="M7 7h10M7 12h10M7 17h10"/></svg>',
            ],
            'nist' => [
                'name' => 'NIST CVE (Radar Vulnerability)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m4.93 4.93 4.24 4.24M14.83 9.17l4.24-4.24M14.83 14.83l4.24 4.24M9.17 14.83l-4.24 4.24"/></svg>',
            ],
            'csirt' => [
                'name' => 'CSIRT (Perisai Respons Insiden)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></svg>',
            ],
            'kampus_merdeka' => [
                'name' => 'Kampus Merdeka (Pilar Pendidikan)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 7 10-5 10 5v2H2z"/><path d="M4 11v8M9 11v8M15 11v8M20 11v8M2 21h20"/></svg>',
            ],
            'linux' => [
                'name' => 'Linux Kernel (Terminal Monitor)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/><path d="m7 8 3 3-3 3"/><line x1="12" y1="14" x2="16" y2="14"/></svg>',
            ],
            'laravel' => [
                'name' => 'Laravel (Kubus Ekosistem)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3-9 5v8l9 5 9-5V8l-9-5z"/><path d="m3 8 9 5 9-5"/><line x1="12" y1="13" x2="12" y2="21"/></svg>',
            ],
            'caddy' => [
                'name' => 'Caddy Proxy (Reverse Proxy)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 8a7 7 0 1 0 0 8"/><circle cx="12" cy="12" r="2.5"/></svg>',
            ],
            'terminal' => [
                'name' => 'Terminal Prompt (Command Line)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/></svg>',
            ],
            'server' => [
                'name' => 'Server Node (Cluster)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>',
            ],
            'database' => [
                'name' => 'Database Storage (MySQL/MariaDB)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>',
            ],
            'shield_lock' => [
                'name' => 'Kunci Pengaman (Shield Lock)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><rect width="8" height="5" x="8" y="11" rx="1"/><path d="M10 11V9a2 2 0 1 1 4 0v2"/></svg>',
            ],
            'cloud' => [
                'name' => 'Cloud Defense (Infrastruktur Awan)',
                'svg' => '<svg viewBox="0 0 24 24" style="height: 22px; width: 22px; flex-shrink: 0;" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/></svg>',
            ],
        ];
    }

    /**
     * Ambil markup SVG bersih untuk kunci preset yang dipilih.
     */
    public static function getPresetSvg(string $key): string
    {
        $lib = self::getPresetLibrary();

        return $lib[$key]['svg'] ?? $lib['shield_lock']['svg'];
    }

    /**
     * Ambil pengaturan teks judul bagian landing page.
     *
     * @return array{badge: string, title: string, subtitle: string}
     */
    public function getSectionSettings(): array
    {
        try {
            if (! Schema::hasTable('site_settings')) {
                return self::DEFAULT_SECTION;
            }

            $row = DB::table('site_settings')->where('setting_key', 'landing_partners_section')->first();
            if ($row === null) {
                return self::DEFAULT_SECTION;
            }

            $decoded = json_decode((string) $row->setting_value, true);
            if (! is_array($decoded)) {
                return self::DEFAULT_SECTION;
            }

            return [
                'badge' => (string) ($decoded['badge'] ?? self::DEFAULT_SECTION['badge']),
                'title' => (string) ($decoded['title'] ?? self::DEFAULT_SECTION['title']),
                'subtitle' => (string) ($decoded['subtitle'] ?? self::DEFAULT_SECTION['subtitle']),
            ];
        } catch (\Throwable $e) {
            return self::DEFAULT_SECTION;
        }
    }

    /**
     * Simpan pengaturan teks bagian landing page.
     */
    public function saveSectionSettings(array $data): void
    {
        $sanitized = [
            'badge' => strip_tags(trim((string) ($data['badge'] ?? self::DEFAULT_SECTION['badge']))),
            'title' => strip_tags(trim((string) ($data['title'] ?? self::DEFAULT_SECTION['title']))),
            'subtitle' => strip_tags(trim((string) ($data['subtitle'] ?? self::DEFAULT_SECTION['subtitle']))),
        ];

        DB::table('site_settings')->updateOrInsert(
            ['setting_key' => 'landing_partners_section'],
            [
                'setting_value' => json_encode($sanitized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]
        );
    }

    /**
     * Ambil seluruh mitra aktif untuk ditampilkan pada running marquee landing page.
     *
     * @return array<int, array{name: string, badge_text: ?string, title_tooltip: string, icon_key: string, safe_svg: string, custom_image_url: ?string}>
     */
    public function getActivePartners(): array
    {
        try {
            if (! Schema::hasTable('technology_partners')) {
                return $this->getDefaultPartners();
            }

            $partners = TechnologyPartner::active()->get();

            if ($partners->isEmpty()) {
                return $this->getDefaultPartners();
            }

            $result = [];
            foreach ($partners as $p) {
                $result[] = [
                    'id' => $p->id,
                    'name' => $p->name,
                    'badge_text' => $p->badge_text,
                    'title_tooltip' => $p->title_tooltip,
                    'icon_key' => $p->icon_key,
                    'safe_svg' => self::getPresetSvg($p->icon_key),
                    'custom_image_url' => $p->custom_image_path ? asset($p->custom_image_path) : null,
                ];
            }

            return $result;
        } catch (\Throwable $e) {
            return $this->getDefaultPartners();
        }
    }

    /**
     * Fallback standar dan teknologi yang benar-benar dipakai (tanpa logo lembaga) jika database belum tersedia.
     */
    protected function getDefaultPartners(): array
    {
        $defaults = [
            ['id' => 'owasp', 'name' => 'OWASP', 'badge_text' => 'Top 10', 'title_tooltip' => 'OWASP Top 10 Application Security Standard', 'icon_key' => 'owasp'],
            ['id' => 'gvisor', 'name' => 'Google', 'badge_text' => 'gVisor', 'title_tooltip' => 'Google gVisor (runsc) Sandbox Kernel', 'icon_key' => 'gvisor'],
            ['id' => 'docker', 'name' => 'docker', 'badge_text' => null, 'title_tooltip' => 'Docker OCI Container Isolation', 'icon_key' => 'docker'],
            ['id' => 'nist', 'name' => 'NIST', 'badge_text' => 'CVE', 'title_tooltip' => 'NIST NVD & CVE Vulnerability Taxonomy', 'icon_key' => 'nist'],
            ['id' => 'linux', 'name' => 'Linux', 'badge_text' => 'Kernel', 'title_tooltip' => 'Linux Foundation & Kernel Sandbox', 'icon_key' => 'linux'],
            ['id' => 'laravel', 'name' => 'Laravel', 'badge_text' => null, 'title_tooltip' => 'Laravel Framework 11', 'icon_key' => 'laravel'],
            ['id' => 'caddy', 'name' => 'Caddy', 'badge_text' => 'Proxy', 'title_tooltip' => 'Caddy Server Reverse Proxy', 'icon_key' => 'caddy'],
        ];

        return array_map(function ($item) {
            $item['safe_svg'] = self::getPresetSvg($item['icon_key']);
            $item['custom_image_url'] = null;

            return $item;
        }, $defaults);
    }
}
