<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TechnologyPartner;
use App\Services\AdminAuditService;
use App\Services\LandingPartnerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PartnerManagementController extends Controller
{
    public function __construct(
        protected LandingPartnerService $partnerService,
        protected AdminAuditService $auditService
    ) {}

    /**
     * Tampilkan halaman kelola logo standar & mitra teknologi di panel admin.
     */
    public function index(Request $request): View
    {
        $sectionSettings = $this->partnerService->getSectionSettings();
        $presetLibrary = LandingPartnerService::getPresetLibrary();

        // Ambil data mitra dari database, atau inisialisasi jika masih kosong
        $partners = TechnologyPartner::orderBy('sort_order', 'asc')->get();

        $adminUser = $request->attributes->get('admin_user');
        $adminOperationalMode = (string) $request->session()->get('admin_operational_mode', 'harian');

        return view('admin.partners.index', [
            'sectionSettings' => $sectionSettings,
            'presetLibrary' => $presetLibrary,
            'partners' => $partners,
            'adminUser' => $adminUser,
            'adminOperationalMode' => $adminOperationalMode,
        ]);
    }

    /**
     * Perbarui teks header bagian Standar & Fondasi Teknologi di landing page.
     */
    public function updateSection(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'badge' => 'required|string|max:60',
            'title' => 'required|string|max:150',
            'subtitle' => 'required|string|max:400',
        ]);

        $this->partnerService->saveSectionSettings($validated);

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'update_landing_partners_section',
            'target_type' => 'site_settings',
            'target_id' => 'landing_partners_section',
            'details' => $validated,
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.partners.index')->with('success', 'Pengaturan teks bagian Standar & Fondasi Teknologi berhasil diperbarui.');
    }

    /**
     * Tambahkan logo standar / mitra baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $validIconKeys = implode(',', array_keys(LandingPartnerService::getPresetLibrary()));

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'badge_text' => 'nullable|string|max:50',
            'title_tooltip' => 'required|string|max:255',
            'icon_key' => 'required|string|in:'.$validIconKeys,
            'sort_order' => 'required|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
            // Gambar hanya raster (PNG/JPG/WEBP), SVG mentah DILARANG KERAS untuk mencegah Stored XSS
            'image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024',
        ]);

        $imagePath = null;
        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file = $request->file('image');
            $ext = $file->getClientOriginalExtension();
            $filename = 'partner-'.Str::uuid().'.'.$ext;
            $file->move(public_path('images/partners'), $filename);
            $imagePath = 'images/partners/'.$filename;
        }

        $partnerId = (string) Str::uuid();

        $partner = TechnologyPartner::create([
            'id' => $partnerId,
            'name' => strip_tags(trim($validated['name'])),
            'badge_text' => isset($validated['badge_text']) ? strip_tags(trim($validated['badge_text'])) : null,
            'title_tooltip' => strip_tags(trim($validated['title_tooltip'])),
            'icon_key' => $validated['icon_key'],
            'custom_image_path' => $imagePath,
            'sort_order' => (int) $validated['sort_order'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'create_technology_partner',
            'target_type' => 'technology_partner',
            'target_id' => $partnerId,
            'details' => [
                'name' => $partner->name,
                'badge_text' => $partner->badge_text,
                'icon_key' => $partner->icon_key,
                'sort_order' => $partner->sort_order,
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.partners.index')->with('success', "Mitra/Standar '{$partner->name}' berhasil ditambahkan.");
    }

    /**
     * Perbarui data logo standar / mitra.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $partner = TechnologyPartner::find($id);
        if ($partner === null) {
            return redirect()->route('admin.partners.index')->with('error', 'Data mitra tidak ditemukan.');
        }

        $validIconKeys = implode(',', array_keys(LandingPartnerService::getPresetLibrary()));

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'badge_text' => 'nullable|string|max:50',
            'title_tooltip' => 'required|string|max:255',
            'icon_key' => 'required|string|in:'.$validIconKeys,
            'sort_order' => 'required|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
        ]);

        $partner->name = strip_tags(trim($validated['name']));
        $partner->badge_text = isset($validated['badge_text']) ? strip_tags(trim($validated['badge_text'])) : null;
        $partner->title_tooltip = strip_tags(trim($validated['title_tooltip']));
        $partner->icon_key = $validated['icon_key'];
        $partner->sort_order = (int) $validated['sort_order'];
        $partner->is_active = $request->boolean('is_active', true);
        $partner->save();

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'update_technology_partner',
            'target_type' => 'technology_partner',
            'target_id' => $partner->id,
            'details' => [
                'name' => $partner->name,
                'badge_text' => $partner->badge_text,
                'icon_key' => $partner->icon_key,
                'sort_order' => $partner->sort_order,
                'is_active' => $partner->is_active,
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.partners.index')->with('success', "Mitra '{$partner->name}' berhasil diperbarui.");
    }

    /**
     * Beralih status aktif/nonaktif logo secara instan.
     */
    public function toggleStatus(Request $request, string $id): RedirectResponse
    {
        $partner = TechnologyPartner::find($id);
        if ($partner === null) {
            return redirect()->route('admin.partners.index')->with('error', 'Data mitra tidak ditemukan.');
        }

        $partner->is_active = ! $partner->is_active;
        $partner->save();

        $statusText = $partner->is_active ? 'diaktifkan' : 'dinonaktifkan';

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'toggle_technology_partner_status',
            'target_type' => 'technology_partner',
            'target_id' => $partner->id,
            'details' => [
                'name' => $partner->name,
                'is_active' => $partner->is_active,
            ],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.partners.index')->with('success', "Logo mitra '{$partner->name}' berhasil {$statusText}.");
    }

    /**
     * Hapus logo mitra.
     */
    public function destroy(Request $request, string $id): RedirectResponse
    {
        $partner = TechnologyPartner::find($id);
        if ($partner === null) {
            return redirect()->route('admin.partners.index')->with('error', 'Data mitra tidak ditemukan.');
        }

        $partnerName = $partner->name;
        $partner->delete();

        $adminUser = $request->attributes->get('admin_user') ?? [
            'id' => (string) auth()->id(),
            'email' => (string) (auth()->user()?->email ?? config('admin.owner_email')),
        ];

        $this->auditService->record([
            'actor_id' => $adminUser['id'],
            'actor_email' => $adminUser['email'],
            'operational_mode' => (string) $request->session()->get('admin_operational_mode', 'harian'),
            'action' => 'delete_technology_partner',
            'target_type' => 'technology_partner',
            'target_id' => $id,
            'details' => ['name' => $partnerName],
            'ip_address' => $request->ip() ?? '127.0.0.1',
            'user_agent' => $request->userAgent() ?? 'Unknown',
        ]);

        return redirect()->route('admin.partners.index')->with('success', "Logo mitra '{$partnerName}' berhasil dihapus.");
    }
}
