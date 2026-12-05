<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class SettingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view_system_company', only: ['index']),
            new Middleware('permission:edit_system_company', only: ['update']),
        ];
    }

    public function index(): View
    {
        $settings = Setting::pluck('value', 'key')->toArray();

        return view('settings.index', compact('settings'));
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'company_tagline' => ['nullable', 'string', 'max:200'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_phone' => ['nullable', 'string', 'max:50'],
            'company_email' => ['nullable', 'email', 'max:120'],
            'company_npwp' => ['nullable', 'string', 'max:60'],
            'company_bank_info' => ['nullable', 'string', 'max:500'],
            'company_logo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,svg', 'max:4096'],
        ]);

        if ($request->hasFile('company_logo')) {
            $file = $request->file('company_logo');
            $filename = 'company-logo-'.time().'.'.$file->getClientOriginalExtension();
            $destPath = public_path('images');
            if (! is_dir($destPath)) {
                mkdir($destPath, 0755, true);
            }
            $file->move($destPath, $filename);
            Setting::set('company_logo', 'images/'.$filename, 'company', 'Logo perusahaan resmi untuk kop cetakan dokumen');
        } elseif ($request->boolean('remove_company_logo')) {
            Setting::set('company_logo', 'assets/media/logos/Logosg.png', 'company', 'Logo perusahaan resmi untuk kop cetakan dokumen');
        }

        $keys = [
            'company_name',
            'company_tagline',
            'company_address',
            'company_phone',
            'company_email',
            'company_npwp',
            'company_bank_info',
        ];

        foreach ($keys as $key) {
            Setting::set($key, (string) ($request->input($key) ?? ''), 'company');
        }

        Cache::flush();

        return redirect()->route('settings.index')->with('success', 'Pengaturan Profil Perusahaan berhasil disimpan.');
    }
}
