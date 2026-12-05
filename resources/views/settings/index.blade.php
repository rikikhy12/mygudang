@extends('layouts.app')

@section('title', 'Pengaturan Perusahaan')
@section('page_title', 'Pengaturan Profil Perusahaan & Kop Dokumen')

@section('content')
<div class="card card-flush shadow-sm">
    <div class="card-header py-4">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-home-2 fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Identitas Perusahaan &amp; Kop Cetakan</h4>
                <span class="text-muted fs-8 fw-semibold">Pengaturan ini otomatis tampil pada header cetak Faktur, Surat Jalan, Laporan, dan Voucher Kas</span>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        <div class="card-body">
            <div class="row g-5">
                <div class="col-md-8">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label required">Nama Perusahaan / Usaha</label>
                            <input type="text" name="company_name" class="form-control form-control-sm form-control-solid" value="{{ old('company_name', $settings['company_name'] ?? 'RIZAL STORE - MYGUDANG ERP') }}" required />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Tagline / Bidang Usaha</label>
                            <input type="text" name="company_tagline" class="form-control form-control-sm form-control-solid" value="{{ old('company_tagline', $settings['company_tagline'] ?? '') }}" placeholder="Contoh: Supplies Daging & Enterprise Logistics" />
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Alamat Lengkap</label>
                            <textarea name="company_address" rows="2" class="form-control form-control-sm form-control-solid" placeholder="Alamat operasional / kantor pusat...">{{ old('company_address', $settings['company_address'] ?? '') }}</textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">No. Telepon / WhatsApp</label>
                            <input type="text" name="company_phone" class="form-control form-control-sm form-control-solid" value="{{ old('company_phone', $settings['company_phone'] ?? '') }}" />
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Email Resmi</label>
                            <input type="email" name="company_email" class="form-control form-control-sm form-control-solid" value="{{ old('company_email', $settings['company_email'] ?? '') }}" />
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">NPWP</label>
                            <input type="text" name="company_npwp" class="form-control form-control-sm form-control-solid" value="{{ old('company_npwp', $settings['company_npwp'] ?? '') }}" />
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Info Rekening Transfer (Catatan Default Faktur)</label>
                            <textarea name="company_bank_info" rows="2" class="form-control form-control-sm form-control-solid" placeholder="Contoh: Bank BCA 123-456-7890 a/n RIZAL STORE">{{ old('company_bank_info', $settings['company_bank_info'] ?? '') }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="p-4 rounded-3 bg-light border border-gray-200 text-center">
                        <label class="form-label d-block mb-3">Logo Perusahaan (Kop Cetakan)</label>
                        @php
                            $logoPath = $settings['company_logo'] ?? 'assets/media/logos/Logosg.png';
                        @endphp
                        <div class="mb-3 d-flex justify-content-center">
                            <img src="{{ asset($logoPath) }}" alt="Logo Perusahaan" class="rounded-3 border bg-white p-2 shadow-xs" style="width: 110px; height: 110px; object-fit: contain;" />
                        </div>
                        <input type="file" name="company_logo" accept="image/*" class="form-control form-control-sm mb-2" />
                        <div class="text-muted fs-9 mb-2">Format: PNG, JPG, WEBP, SVG (Maks. 4MB)</div>
                        <div class="form-check form-check-inline justify-content-center">
                            <input class="form-check-input" type="checkbox" name="remove_company_logo" value="1" id="resetLogoCheck" />
                            <label class="form-check-label fs-8 text-muted" for="resetLogoCheck">Kembalikan ke logo default</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if(auth()->user()?->hasPermission('edit_system_company'))
        <div class="card-footer d-flex justify-content-end gap-2 bg-white border-top py-3">
            <button type="submit" class="btn btn-sm btn-primary fw-bold">
                <i class="ki-outline ki-check-circle fs-5 me-1"></i> Simpan Pengaturan Perusahaan
            </button>
        </div>
        @endif
    </form>
</div>
@endsection
