<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>@yield('title', 'Dashboard') | MYGUDANG ERP</title>

    <!-- Brand Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('assets/media/logos/Logosg.png') }}" />

    <!-- GT Walsheim Pro Font Stylesheet (BukuTamu Weight Standard) -->
    <link href="{{ asset('assets/css/gt-walsheim.css') }}" rel="stylesheet" type="text/css" />

    <!-- Metronic 8.2 Global, DataTables, Core & KeenIcons Stylesheets -->
    <link href="{{ asset('assets/plugins/global/plugins.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/plugins/custom/datatables/datatables.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/style.bundle.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/keenicons.bundle.css') }}" rel="stylesheet" type="text/css" />

    <!-- Bootstrap Icons (Fallback for existing module icons, non-blocking) -->
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" media="print" onload="this.media='all'" />
    <noscript><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" /></noscript>

    <!-- Standardized Metronic 8.2 Clean Layout Stylesheet -->
    <link href="{{ asset('assets/css/custom-layout.css') }}" rel="stylesheet" type="text/css" />

    @yield('styles')
</head>

<body class="bg-light">
    @php
        $user = auth()->user();
        $userName = $user->name ?? 'User';
        $userRole = $user?->roles->pluck('display_name')->first() ?? 'Staff';
        $userInitials = strtoupper(substr($userName, 0, 2));

        // Map Bootstrap icon classes in dbMenus to Metronic 8.2 KeenIcons
        $biToKiMap = [
            'bi-speedometer2' => 'ki-outline ki-element-11',
            'bi-diagram-3-fill' => 'ki-outline ki-chart-pie-3',
            'bi-tags-fill' => 'ki-outline ki-tag',
            'bi-box-seam-fill' => 'ki-outline ki-package',
            'bi-box-seam' => 'ki-outline ki-package',
            'bi-patch-check-fill' => 'ki-outline ki-verify',
            'bi-people-fill' => 'ki-outline ki-people',
            'bi-geo-alt-fill' => 'ki-outline ki-geolocation',
            'bi-building' => 'ki-outline ki-home-2',
            'bi-box-arrow-in-right' => 'ki-outline ki-entrance-left',
            'bi-file-earmark-text' => 'ki-outline ki-document',
            'bi-cart-check-fill' => 'ki-outline ki-handcart',
            'bi-box-arrow-in-down' => 'ki-outline ki-delivery-3',
            'bi-receipt' => 'ki-outline ki-bill',
            'bi-box-arrow-left' => 'ki-outline ki-exit-left',
            'bi-calculator-fill' => 'ki-outline ki-calculator',
            'bi-bag-check-fill' => 'ki-outline ki-basket-ok',
            'bi-truck' => 'ki-outline ki-delivery',
            'bi-receipt-cutoff' => 'ki-outline ki-cheque',
            'bi-arrow-return-left' => 'ki-outline ki-arrows-loop',
            'bi-bar-chart-line-fill' => 'ki-outline ki-chart-line-up',
            'bi-award-fill' => 'ki-outline ki-award',
            'bi-diagram-2-fill' => 'ki-outline ki-abstract-26',
            'bi-bezier2' => 'ki-outline ki-route',
            'bi-gear-wide-connected' => 'ki-outline ki-setting-2',
            'bi-boxes' => 'ki-outline ki-cube-2',
            'bi-card-list' => 'ki-outline ki-notepad',
            'bi-sliders' => 'ki-outline ki-setting-4',
            'bi-arrow-left-right' => 'ki-outline ki-arrow-right-left',
            'bi-laptop' => 'ki-outline ki-laptop',
            'bi-wallet2' => 'ki-outline ki-wallet',
            'bi-piggy-bank-fill' => 'ki-outline ki-bank',
            'bi-arrow-down-left-circle-fill' => 'ki-outline ki-arrow-down-left',
            'bi-arrow-up-right-circle-fill' => 'ki-outline ki-arrow-up-right',
            'bi-journal-bookmark-fill' => 'ki-outline ki-book-open',
            'bi-book-half' => 'ki-outline ki-book',
            'bi-scale' => 'ki-outline ki-chart-simple',
            'bi-graph-up-arrow' => 'ki-outline ki-graph-up',
            'bi-file-earmark-spreadsheet-fill' => 'ki-outline ki-some-files',
            'bi-clock-history' => 'ki-outline ki-time',
            'bi-person-gear' => 'ki-outline ki-profile-user',
            'bi-shield-lock-fill' => 'ki-outline ki-security-user',
            'bi-database-gear' => 'ki-outline ki-data',
            'bi-printer' => 'ki-outline ki-printer',
        ];
    @endphp

    <div class="erp-layout">
        <!-- Mobile Sidebar Backdrop -->
        <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleMobileSidebar(false)"></div>

        <!-- Sidebar (Kiri) - Metronic 8.2 Clean Dark Slate -->
        <aside class="erp-sidebar" id="erpSidebar">
            <div class="sidebar-brand">
                <a href="{{ route('dashboard') }}" class="sidebar-brand-link">
                    <img
                        src="{{ asset('assets/media/logos/Logosg.png') }}"
                        alt="MYGUDANG Logo"
                        style="height: 32px; width: 32px; object-fit: contain; border-radius: 8px; background: #ffffff; padding: 2px;"
                    />
                    <span class="sidebar-brand-text fs-7 fw-bolder text-white text-uppercase text-truncate">MYGUDANG</span>
                </a>

                <button type="button" class="sidebar-collapse-btn d-none d-lg-flex" onclick="toggleDesktopSidebar()" title="Perkecil / Perlebar Sidebar">
                    <i class="ki-outline ki-left fs-6" id="sidebarCollapseIcon"></i>
                </button>
                <button type="button" class="sidebar-collapse-btn d-lg-none" onclick="toggleMobileSidebar(false)" title="Tutup Menu">
                    <i class="ki-outline ki-cross fs-6"></i>
                </button>
            </div>

            <!-- Menu Scroll Area (Dynamic from Database) -->
            <div class="sidebar-nav">
                @if(isset($dbMenus) && $dbMenus->isNotEmpty())
                    @php
                        $groupedMenus = $dbMenus->groupBy('section');
                    @endphp
                    @foreach($groupedMenus as $sectionName => $menuItems)
                        @php
                            $visibleItems = $menuItems->filter(function ($item) use ($user) {
                                return $item->isAccessibleBy($user);
                            });
                        @endphp
                        @if($visibleItems->isNotEmpty())
                            @if($sectionName)
                                <div class="menu-section-title">{{ $sectionName }}</div>
                            @endif
                            @foreach($visibleItems as $menu)
                                @php
                                    $rawIcon = trim((string) ($menu->icon ?? ''));
                                    $baseIcon = explode(' ', $rawIcon)[0] ?? '';
                                    $iconClass = $biToKiMap[$baseIcon] ?? ($baseIcon !== '' ? 'bi '.$baseIcon : 'ki-outline ki-abstract-8');
                                @endphp
                                <a
                                    href="{{ $menu->resolved_url }}"
                                    class="sidebar-link {{ $menu->isActiveRoute() ? 'active' : '' }}"
                                    title="{{ $menu->name }}"
                                >
                                    <i class="{{ $iconClass }} menu-icon"></i>
                                    <span class="menu-label">{{ $menu->name }}</span>
                                    @if($menu->badge)
                                        <span class="badge {{ $menu->badge_color ?? 'badge-light-primary' }} fs-9 ms-auto menu-badge">{{ $menu->badge }}</span>
                                    @endif
                                </a>
                            @endforeach
                        @endif
                    @endforeach
                @else
                    <div class="menu-section-title">Menu Utama</div>
                    <a href="{{ route('dashboard') }}" class="sidebar-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <i class="ki-outline ki-element-11 menu-icon"></i>
                        <span class="menu-label">Executive Dashboard</span>
                    </a>
                @endif
            </div>

            <!-- Sidebar User Profile & Logout (BukuTamu Standard) -->
            <div class="sidebar-user-footer p-3 border-top border-secondary border-opacity-10 bg-black bg-opacity-20 d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2 overflow-hidden">
                    <div class="symbol symbol-35px symbol-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold fs-7 flex-shrink-0">
                        {{ $userInitials }}
                    </div>
                    <div class="sidebar-user-meta overflow-hidden">
                        <div class="text-white fw-bold fs-7 text-truncate">{{ $userName }}</div>
                        <div class="text-secondary text-truncate" style="font-size: 0.7rem;">{{ $userRole }}</div>
                    </div>
                </div>

                <form method="POST" action="{{ route('logout') }}" class="sidebar-logout-form d-inline">
                    @csrf
                    <button type="submit" class="btn btn-icon btn-sm btn-light-danger" title="Keluar Akun">
                        <i class="ki-outline ki-exit-right fs-5"></i>
                    </button>
                </form>
            </div>
        </aside>

        <!-- Main Body Area -->
        <div class="erp-main">
            <!-- Header Topbar (64px Metronic Clean Standard) -->
            <header class="erp-header">
                <div class="d-flex align-items-center gap-2 gap-md-3 flex-grow-1 min-w-0 me-2">
                    <button type="button" class="btn btn-icon btn-sm btn-light d-lg-none flex-shrink-0" onclick="toggleMobileSidebar()" title="Buka Menu">
                        <i class="ki-outline ki-abstract-14 fs-3"></i>
                    </button>
                    <div class="min-w-0 flex-grow-1">
                        <h4 class="fw-bold mb-0 text-dark text-truncate fs-6 fs-lg-5">@yield('page_title', 'Executive Dashboard')</h4>
                        <div class="text-muted small fs-8 d-none d-xl-block text-truncate">MYGUDANG ERP &bull; Rizal Store Management System</div>
                    </div>
                </div>

                <!-- Quick Spotlight Search Trigger (Ctrl + K) -->
                <div class="d-none d-md-flex align-items-center mx-3" style="width: 300px; max-width: 340px;">
                    <div class="header-search-trigger" onclick="openSpotlightSearch()" title="Pencarian Cepat Menu & Transaksi (Ctrl + K)">
                        <div class="d-flex align-items-center gap-2 text-muted text-truncate">
                            <i class="ki-outline ki-magnifier fs-5 text-primary"></i>
                            <span class="fs-8 fw-semibold text-truncate">Cari menu &amp; transaksi...</span>
                        </div>
                        <kbd class="badge bg-white text-gray-700 border border-gray-300 px-2 py-1 fs-9 fw-bold">Ctrl+K</kbd>
                    </div>
                </div>

                <!-- Header Right Actions -->
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <button type="button" class="btn btn-icon btn-sm btn-light d-md-none" onclick="openSpotlightSearch()" title="Pencarian Cepat (Ctrl + K)">
                        <i class="ki-outline ki-magnifier fs-4"></i>
                    </button>

                    @if($user && $user->hasPermission('view_system_maintenance'))
                        <a href="{{ route('maintenance.backup', ['format' => 'sql']) }}" class="btn btn-sm btn-light-success fw-bold d-none d-lg-inline-flex align-items-center" title="Unduh Cadangan Database (.sql)">
                            <i class="ki-outline ki-cloud-download fs-5 me-1"></i>Backup
                        </a>
                    @endif

                    <div class="d-none d-xl-flex align-items-center gap-2 bg-light px-3 py-1 rounded-2 border">
                        <i class="ki-outline ki-user fs-5 text-primary"></i>
                        <span class="fs-8 fw-bold text-gray-800 text-truncate" style="max-width: 130px;">{{ $userName }}</span>
                        <span class="badge badge-light-primary fw-bold fs-9">{{ $userRole }}</span>
                    </div>

                    <button type="button" class="btn btn-icon btn-sm btn-light d-none d-lg-inline-flex" onclick="toggleFullscreenMode()" title="Mode Layar Penuh">
                        <i class="ki-outline ki-maximize fs-4" id="fullscreenIcon"></i>
                    </button>

                    <form method="POST" action="{{ route('logout') }}" class="d-inline d-lg-none">
                        @csrf
                        <button type="submit" class="btn btn-icon btn-sm btn-light-danger" title="Keluar Akun">
                            <i class="ki-outline ki-exit-right fs-4"></i>
                        </button>
                    </form>
                </div>
            </header>

            <!-- Content Area -->
            <main class="erp-content-area">
                <!-- Flash Alerts -->
                @if(session('success'))
                    <div class="alert alert-dismissible bg-light-success d-flex align-items-center p-4 mb-5 border border-success border-dashed rounded-3">
                        <i class="ki-outline ki-check-circle fs-2 text-success me-3"></i>
                        <div class="d-flex flex-column">
                            <span class="text-success fw-bold fs-7">{{ session('success') }}</span>
                        </div>
                        <button type="button" class="btn btn-icon btn-sm ms-auto" data-bs-dismiss="alert">
                            <i class="ki-outline ki-cross fs-3 text-success"></i>
                        </button>
                    </div>
                @endif

                @if(session('error'))
                    <div class="alert alert-dismissible bg-light-danger d-flex align-items-center p-4 mb-5 border border-danger border-dashed rounded-3">
                        <i class="ki-outline ki-information-5 fs-2 text-danger me-3"></i>
                        <div class="d-flex flex-column">
                            <span class="text-danger fw-bold fs-7">{{ session('error') }}</span>
                        </div>
                        <button type="button" class="btn btn-icon btn-sm ms-auto" data-bs-dismiss="alert">
                            <i class="ki-outline ki-cross fs-3 text-danger"></i>
                        </button>
                    </div>
                @endif

                @if($errors->any())
                    <div class="alert alert-dismissible bg-light-danger d-flex align-items-center p-4 mb-5 border border-danger border-dashed rounded-3">
                        <i class="ki-outline ki-cross-circle fs-2 text-danger me-3"></i>
                        <div class="d-flex flex-column">
                            <strong class="text-danger fs-7">Perhatian:</strong>
                            <ul class="mb-0 ps-3 text-danger fs-8">
                                @foreach($errors->all() as $err)
                                    <li>{{ $err }}</li>
                                @endforeach
                            </ul>
                        </div>
                        <button type="button" class="btn btn-icon btn-sm ms-auto" data-bs-dismiss="alert">
                            <i class="ki-outline ki-cross fs-3 text-danger"></i>
                        </button>
                    </div>
                @endif

                @yield('content')
            </main>

            <!-- Footer -->
            <footer class="erp-footer">
                <span>{{ date('Y') }} &copy; <strong class="text-gray-800">MYGUDANG ERP</strong> &bull; Rizal Store</span>
                <span class="badge badge-light-primary fw-bold">Metronic 8.2 Integrated</span>
            </footer>
        </div>
    </div>

    <!-- Metronic Javascript Bundles -->
    <script src="{{ asset('assets/plugins/global/plugins.bundle.js') }}"></script>
    <script src="{{ asset('assets/plugins/custom/datatables/datatables.bundle.js') }}"></script>
    <script src="{{ asset('assets/js/scripts.bundle.js') }}"></script>

    <script>
        function toggleDesktopSidebar() {
            const sidebar = document.getElementById('erpSidebar');
            const icon = document.getElementById('sidebarCollapseIcon');
            if (!sidebar) return;
            const collapsed = sidebar.classList.toggle('is-collapsed');
            if (icon) {
                icon.classList.toggle('ki-left', !collapsed);
                icon.classList.toggle('ki-right', collapsed);
            }
            try {
                localStorage.setItem('mygudang_sidebar_collapsed', collapsed ? '1' : '0');
            } catch (e) {}
        }

        function toggleMobileSidebar(forceState) {
            if (typeof forceState === 'boolean') {
                document.body.classList.toggle('mobile-sidebar-open', forceState);
            } else {
                document.body.classList.toggle('mobile-sidebar-open');
            }
        }

        // Backward-compatible helper for any view calling toggleSidebar()
        function toggleSidebar() {
            if (window.innerWidth < 992) {
                toggleMobileSidebar();
            } else {
                toggleDesktopSidebar();
            }
        }

        function toggleFullscreenMode() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen?.().catch(() => {});
            } else {
                document.exitFullscreen?.().catch(() => {});
            }
        }

        // Restore persisted desktop sidebar collapse state
        (function () {
            try {
                if (window.innerWidth >= 992 && localStorage.getItem('mygudang_sidebar_collapsed') === '1') {
                    const sidebar = document.getElementById('erpSidebar');
                    const icon = document.getElementById('sidebarCollapseIcon');
                    if (sidebar) sidebar.classList.add('is-collapsed');
                    if (icon) {
                        icon.classList.remove('ki-left');
                        icon.classList.add('ki-right');
                    }
                }
            } catch (e) {}
        })();

        // Prevent Bootstrap dropdown menus inside .table-responsive from clipping or forcing inner scrollbars
        (function () {
            const portalMap = new WeakMap();
            document.addEventListener('show.bs.dropdown', function (e) {
                const toggle = e.target;
                if (!toggle || !toggle.closest('.table-responsive')) return;
                const parent = toggle.closest('.dropdown, .btn-group') || toggle.parentElement;
                const menu = parent ? parent.querySelector(':scope > .dropdown-menu') : null;
                if (!menu) return;

                portalMap.set(toggle, { menu, parent });
                document.body.appendChild(menu);

                requestAnimationFrame(() => {
                    const rect = toggle.getBoundingClientRect();
                    menu.style.position = 'fixed';
                    menu.style.zIndex = '9999';
                    menu.style.inset = 'auto';
                    menu.style.transform = 'none';
                    menu.style.minWidth = Math.max(165, rect.width) + 'px';

                    const menuRect = menu.getBoundingClientRect();
                    const spaceBelow = window.innerHeight - rect.bottom;
                    const top = (spaceBelow < menuRect.height + 12 && rect.top > menuRect.height + 12)
                        ? (rect.top - menuRect.height - 4)
                        : (rect.bottom + 4);
                    const left = Math.max(8, Math.min(window.innerWidth - menuRect.width - 8, rect.right - menuRect.width));

                    menu.style.top = top + 'px';
                    menu.style.left = left + 'px';
                });
            });

            document.addEventListener('hidden.bs.dropdown', function (e) {
                const info = portalMap.get(e.target);
                if (!info) return;
                const { menu, parent } = info;
                menu.style.position = '';
                menu.style.zIndex = '';
                menu.style.top = '';
                menu.style.left = '';
                menu.style.inset = '';
                menu.style.transform = '';
                parent.appendChild(menu);
                portalMap.delete(e.target);
            });
        })();

        // Direct Shortcuts: Alt+A (Tagihan AP), Alt+R (Faktur AR)
        document.addEventListener('keydown', function (e) {
            if (e.altKey && e.key.toLowerCase() === 'a') {
                e.preventDefault();
                window.location.href = "{{ route('procurement.invoices.index') }}";
            } else if (e.altKey && e.key.toLowerCase() === 'r') {
                e.preventDefault();
                window.location.href = "{{ route('sales.invoices.index') }}";
            }
        });

        // No-refresh AJAX submission for forms marked data-ajax-preserve="true"
        // Keeps all dynamic rows & user inputs intact when validation errors occur
        document.addEventListener('submit', async function (e) {
            const form = e.target;
            if (!form || !form.matches('form[data-ajax-preserve="true"]')) {
                return;
            }
            if (!form.checkValidity()) {
                return;
            }

            e.preventDefault();

            const submitter = e.submitter || form.querySelector('button[type="submit"]');
            const submitButtons = form.querySelectorAll('button[type="submit"]');
            const originalHtml = submitter ? submitter.innerHTML : '';

            submitButtons.forEach((btn) => { btn.disabled = true; });
            if (submitter) {
                submitter.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Memproses...';
            }

            const existingAlert = document.getElementById('ajaxFormErrorAlert');
            if (existingAlert) {
                existingAlert.remove();
            }

            const showAjaxErrors = (messages) => {
                const container = document.querySelector('.erp-content-area') || form.parentElement;
                const alertEl = document.createElement('div');
                alertEl.id = 'ajaxFormErrorAlert';
                alertEl.className = 'alert alert-dismissible bg-light-danger d-flex align-items-center p-4 mb-5 border border-danger border-dashed rounded-3';

                const iconEl = document.createElement('i');
                iconEl.className = 'ki-outline ki-cross-circle fs-2 text-danger me-3 flex-shrink-0';
                alertEl.appendChild(iconEl);

                const bodyEl = document.createElement('div');
                bodyEl.className = 'd-flex flex-column';

                const titleEl = document.createElement('strong');
                titleEl.className = 'text-danger fs-7';
                titleEl.textContent = 'Perhatian:';
                bodyEl.appendChild(titleEl);

                const ulEl = document.createElement('ul');
                ulEl.className = 'mb-0 ps-3 text-danger fs-8';
                messages.forEach((msg) => {
                    const li = document.createElement('li');
                    li.textContent = msg;
                    ulEl.appendChild(li);
                });
                bodyEl.appendChild(ulEl);
                alertEl.appendChild(bodyEl);

                const closeBtn = document.createElement('button');
                closeBtn.type = 'button';
                closeBtn.className = 'btn btn-icon btn-sm ms-auto';
                closeBtn.innerHTML = '<i class="ki-outline ki-cross fs-3 text-danger"></i>';
                closeBtn.addEventListener('click', () => alertEl.remove());
                alertEl.appendChild(closeBtn);

                container.prepend(alertEl);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            };

            try {
                const formData = new FormData(form);
                if (submitter && submitter.name) {
                    formData.set(submitter.name, submitter.value);
                }

                const response = await fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                });

                const contentType = response.headers.get('content-type') || '';
                if (contentType.includes('application/json')) {
                    const data = await response.json();
                    if (response.ok && data.success) {
                        window.location.href = data.redirect || window.location.href;
                        return;
                    }

                    const messages = [];
                    if (data.errors && typeof data.errors === 'object') {
                        Object.values(data.errors).forEach((arr) => {
                            if (Array.isArray(arr)) {
                                arr.forEach((m) => messages.push(String(m)));
                            } else if (arr) {
                                messages.push(String(arr));
                            }
                        });
                    }
                    if (messages.length === 0) {
                        messages.push(data.message || 'Terjadi kesalahan validasi. Silakan periksa kembali isian formulir.');
                    }
                    showAjaxErrors(messages);
                } else if (response.ok && response.redirected) {
                    window.location.href = response.url;
                    return;
                } else {
                    showAjaxErrors(['Terjadi kesalahan saat menyimpan data (HTTP ' + response.status + '). Silakan cek kembali input Anda.']);
                }
            } catch (err) {
                showAjaxErrors(['Gagal terhubung ke server. Periksa koneksi Anda lalu coba simpan lagi.']);
            } finally {
                submitButtons.forEach((btn) => { btn.disabled = false; });
                if (submitter) {
                    submitter.innerHTML = originalHtml;
                }
            }
        });

        // Initialize Select2 across all elements with data-control="select2"
        $(document).ready(function () {
            if ($.fn.select2) {
                $('[data-control="select2"]').each(function () {
                    const el = $(this);
                    if (!el.hasClass('select2-hidden-accessible')) {
                        const placeholder = el.data('placeholder') || el.attr('placeholder') || 'Pilih Opsi...';
                        const allowClear = el.data('allow-clear') !== undefined ? Boolean(el.data('allow-clear')) : true;
                        const hideSearch = Boolean(el.data('hide-search'));
                        const modalParent = el.closest('.modal');

                        el.select2({
                            placeholder: placeholder,
                            allowClear: allowClear,
                            minimumResultsForSearch: hideSearch ? Infinity : 0,
                            dropdownParent: modalParent.length ? modalParent : null,
                            width: '100%'
                        });
                    }
                });
            }
        });

        // Initialize DataTables with automatic Column Header Search
        $(document).ready(function () {
            if ($.fn.DataTable) {
                $.fn.dataTable.ext.errMode = 'none';

                $('.datatable, .dataTable').each(function () {
                    const tableEl = $(this);

                    if (
                        this.id === 'itemsTable' || this.id === 'stepsTable' || this.id === 'bomItemsTable' ||
                        this.id === 'cartTable' || this.id === 'soTable' || this.id === 'poTable' || this.id === 'lookupTable' ||
                        this.closest('#depositModal') || this.closest('#paymentModal') || this.closest('#shiftModal') ||
                        tableEl.hasClass('no-datatable-init') || tableEl.hasClass('no-datatable') || tableEl.closest('.print-container').length > 0
                    ) {
                        return;
                    }

                    if (tableEl.find('tbody tr td[colspan]').length > 0) {
                        return;
                    }

                    if (
                        tableEl.closest('.card-body').find('.pagination, nav[role="navigation"]').length > 0 ||
                        tableEl.parent().next('.px-4').find('.pagination, nav[role="navigation"]').length > 0
                    ) {
                        return;
                    }

                    if (!$.fn.DataTable.isDataTable(this)) {
                        tableEl.DataTable({
                            language: {
                                lengthMenu: "Tampilkan _MENU_ baris",
                                info: "Menampilkan _START_ s/d _END_ dari _TOTAL_ data",
                                infoEmpty: "Tidak ada data yang tersedia",
                                zeroRecords: "Tidak ditemukan data yang sesuai",
                                paginate: {
                                    first: "Awal",
                                    last: "Akhir",
                                    next: '<i class="ki-outline ki-right fs-7"></i>',
                                    previous: '<i class="ki-outline ki-left fs-7"></i>'
                                }
                            },
                            responsive: true,
                            pageLength: 10,
                            lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "Semua"]],
                            order: [],
                            columnDefs: [
                                { targets: 'no-sort', orderable: false }
                            ],
                            dom: "<'table-responsive'tr>" +
                                 "<'row mt-3 align-items-center'<'col-md-6 d-flex align-items-center gap-3 flex-wrap text-muted fs-7'li><'col-md-6 d-flex justify-content-md-end justify-content-start mt-2 mt-md-0'p>>",
                            initComplete: function () {
                                const api = this.api();
                                const thead = $(api.table().header()).parent();

                                if (thead.find('tr.column-search-row').length === 0) {
                                    const searchRow = $('<tr class="column-search-row bg-light"></tr>');

                                    api.columns().every(function () {
                                        const column = this;
                                        const th = $(column.header());
                                        const isNoSort = th.hasClass('no-sort') || th.text().toLowerCase().includes('aksi') || th.text().trim() === '';

                                        const cell = $('<th class="py-1 px-2 border-bottom"></th>');
                                        if (!isNoSort) {
                                            const headerText = th.text().trim();
                                            const input = $(`<input type="text" class="form-control form-control-sm" placeholder="Filter ${headerText}..." style="min-width: 70px;" />`);

                                            input.on('keyup change clear input', function () {
                                                if (column.search() !== this.value) {
                                                    column.search(this.value).draw();
                                                }
                                            });

                                            input.on('click', function (e) {
                                                e.stopPropagation();
                                            });

                                            cell.append(input);
                                        }
                                        searchRow.append(cell);
                                    });

                                    $(api.table().header()).after(searchRow);
                                }
                            }
                        });
                    }
                });
            }
        });
    </script>

    @include('partials.spotlight_modal')
    @include('partials.quick_modals')

    @yield('scripts')
</body>
</html>
