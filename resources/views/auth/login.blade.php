<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Login | MYGUDANG ERP</title>

    <!-- Brand Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('assets/media/logos/Logosg.png') }}" />

    <!-- GT Walsheim Pro Font Stylesheet (BukuTamu Weight Standard) -->
    <link href="{{ asset('assets/css/gt-walsheim.css') }}" rel="stylesheet" type="text/css" />

    <!-- Metronic 8.2 Global, Core & KeenIcons Stylesheets -->
    <link href="{{ asset('assets/plugins/global/plugins.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/style.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/keenicons.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/custom-layout.css') }}" rel="stylesheet" type="text/css" />
</head>
<body class="bg-light">
    <div class="auth-wrapper">
        <div class="auth-card-clean text-center">
            <div class="mb-3">
                <img
                    src="{{ asset('assets/media/logos/Logosg.png') }}"
                    alt="MYGUDANG ERP"
                    style="height: 64px; width: 64px; object-fit: contain; border-radius: 12px; box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);"
                />
            </div>

            <h1 class="auth-title">MYGUDANG ERP</h1>
            <p class="auth-desc">Sistem Manajemen Gudang, Penjualan, Pembelian &amp; Akuntansi</p>

            @if($errors->any())
                <div class="alert alert-danger d-flex align-items-center p-3 mb-4 fs-7 border border-danger rounded-3 text-start">
                    <i class="ki-outline ki-cross-circle fs-4 text-danger me-2 flex-shrink-0"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger d-flex align-items-center p-3 mb-4 fs-7 border border-danger rounded-3 text-start">
                    <i class="ki-outline ki-cross-circle fs-4 text-danger me-2 flex-shrink-0"></i>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('login.post') }}" autocomplete="on">
                @csrf

                <div class="input-group-clean">
                    <label for="emailInput">Email Akun Pengguna</label>
                    <div class="input-wrap">
                        <i class="ki-outline ki-sms field-icon"></i>
                        <input
                            id="emailInput"
                            name="email"
                            type="email"
                            class="form-control-sm"
                            value="{{ old('email') }}"
                            placeholder="Masukkan email akun (contoh: admin@erp.local)"
                            required
                            autofocus
                        />
                    </div>
                </div>

                <div class="input-group-clean">
                    <label for="passwordInput">Password</label>
                    <div class="input-wrap">
                        <i class="ki-outline ki-key field-icon"></i>
                        <input
                            id="passwordInput"
                            name="password"
                            type="password"
                            class="form-control-sm"
                            placeholder="••••••••"
                            required
                        />
                        <button
                            type="button"
                            class="pwd-toggle"
                            onclick="togglePasswordVisibility()"
                            title="Lihat / Sembunyikan Password"
                        >
                            <i class="ki-outline ki-eye fs-5" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between my-3 px-1 text-start">
                    <label class="form-check form-check-custom form-check-solid cursor-pointer" for="rememberMe">
                        <input
                            class="form-check-input h-16px w-16px"
                            type="checkbox"
                            name="remember"
                            id="rememberMe"
                            {{ old('remember', true) ? 'checked' : '' }}
                        />
                        <span class="form-check-label fs-8 fw-semibold text-gray-700 ms-2">Ingat Saya (Simpan Sesi Login)</span>
                    </label>
                </div>

                <button type="submit" class="btn-auth-submit">
                    <span>Masuk ke Dashboard</span>
                </button>
            </form>

            <div class="text-center mt-4 pt-3 border-top border-gray-200 text-muted fs-8">
                &copy; {{ date('Y') }} <strong>MYGUDANG ERP</strong> &bull; Rizal Store
            </div>
        </div>
    </div>

    <script>
        function togglePasswordVisibility() {
            const input = document.getElementById('passwordInput');
            const icon = document.getElementById('togglePasswordIcon');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('ki-eye');
                icon.classList.add('ki-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('ki-eye-slash');
                icon.classList.add('ki-eye');
            }
        }
    </script>
</body>
</html>
