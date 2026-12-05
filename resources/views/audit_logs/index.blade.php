@extends('layouts.app')

@section('title', 'Audit Log Aktivitas')
@section('page_title', 'Audit Log & Jejak Aktivitas Sistem')

@section('content')
<div class="card card-flush shadow-sm">
    <div class="card-header py-4 flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-time fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Riwayat Audit Log Aktivitas</h4>
                <span class="text-muted fs-8 fw-semibold">Catatan otomatis login, pembuatan, perubahan, pembatalan, dan penghapusan data penting</span>
            </div>
        </div>
    </div>

    <div class="card-body">
        <form method="GET" action="{{ route('audit-logs.index') }}" class="row g-3 mb-5 p-4 rounded-3 bg-light border border-gray-200">
            <div class="col-md-2">
                <label class="form-label">Dari Tanggal</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="{{ request('date_from') }}" />
            </div>
            <div class="col-md-2">
                <label class="form-label">Sampai Tanggal</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="{{ request('date_to') }}" />
            </div>
            <div class="col-md-2">
                <label class="form-label">Pengguna</label>
                <select name="user_id" class="form-select form-select-sm">
                    <option value="">Semua User</option>
                    @foreach($users as $u)
                        <option value="{{ $u->id }}" {{ request('user_id') == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Modul</label>
                <select name="module" class="form-select form-select-sm">
                    <option value="">Semua Modul</option>
                    @foreach($modules as $m)
                        <option value="{{ $m }}" {{ request('module') === $m ? 'selected' : '' }}>{{ $m }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Aksi</label>
                <select name="action" class="form-select form-select-sm">
                    <option value="">Semua Aksi</option>
                    @foreach($actions as $a)
                        <option value="{{ $a }}" {{ request('action') === $a ? 'selected' : '' }}>{{ $a }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Cari Ref / Ket.</label>
                <div class="d-flex gap-1">
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Cari..." />
                    <button type="submit" class="btn btn-sm btn-primary"><i class="ki-outline ki-magnifier fs-5"></i></button>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-row-dashed table-row-gray-200 align-middle fs-7 no-datatable">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>User</th>
                        <th>Modul</th>
                        <th>Aksi</th>
                        <th>Referensi</th>
                        <th>Keterangan</th>
                        <th>IP &amp; Perangkat</th>
                        <th class="text-end">Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        @php
                            $badgeClass = match ($log->action) {
                                'CREATE', 'LOGIN' => 'badge-light-success',
                                'UPDATE' => 'badge-light-primary',
                                'CANCEL', 'LOGOUT' => 'badge-light-warning',
                                'DELETE' => 'badge-light-danger',
                                default => 'badge-light-secondary',
                            };
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                            <td class="fw-bold text-gray-900">{{ $log->user_name ?: 'System' }}</td>
                            <td>{{ $log->module }}</td>
                            <td><span class="badge {{ $badgeClass }} fs-9">{{ $log->action }}</span></td>
                            <td class="font-monospace fs-8">{{ $log->reference_no ?: '-' }}</td>
                            <td>{{ $log->description ?: '-' }}</td>
                            <td class="fs-8 text-muted">
                                <div>{{ $log->ip_address ?: '-' }}</div>
                                <div>{{ $log->computer_name ?: '-' }}</div>
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-xs btn-light-primary fw-bold" onclick="openAuditDetail({{ $log->id }})">
                                    <i class="ki-outline ki-eye fs-6"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-5">Belum ada catatan audit log yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-center mt-4 flex-wrap gap-2">
            <div class="text-muted fs-8">Menampilkan {{ $logs->firstItem() ?? 0 }} s/d {{ $logs->lastItem() ?? 0 }} dari {{ $logs->total() }} log</div>
            <div>{{ $logs->links() }}</div>
        </div>
    </div>
</div>

<!-- Modal Detail Audit Log -->
<div class="modal fade" id="auditDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-3">
                <h5 class="modal-title fw-bold">Detail Perubahan Audit Log</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="auditDetailBody">
                <div class="text-center py-5 text-muted">Memuat data...</div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
async function openAuditDetail(id) {
    const body = document.getElementById('auditDetailBody');
    body.innerHTML = '<div class="text-center py-5 text-muted">Memuat detail log...</div>';
    const modal = new bootstrap.Modal(document.getElementById('auditDetailModal'));
    modal.show();

    try {
        const res = await fetch(`{{ url('/audit-logs') }}/${id}`, { headers: { 'Accept': 'application/json' } });
        const d = await res.json();
        const oldJson = d.old_values ? JSON.stringify(d.old_values, null, 2) : '-';
        const newJson = d.new_values ? JSON.stringify(d.new_values, null, 2) : '-';
        body.innerHTML = `
            <div class="row g-3 mb-4 fs-7">
                <div class="col-md-6"><strong>User:</strong> ${d.user || '-'}</div>
                <div class="col-md-6"><strong>Waktu:</strong> ${d.created_at || '-'}</div>
                <div class="col-md-6"><strong>Modul / Aksi:</strong> ${d.module || '-'} (${d.action || '-'})</div>
                <div class="col-md-6"><strong>Referensi:</strong> ${d.reference_no || '-'}</div>
                <div class="col-md-6"><strong>IP Address:</strong> ${d.ip_address || '-'}</div>
                <div class="col-md-6"><strong>Perangkat:</strong> ${d.computer_name || '-'}</div>
                <div class="col-12"><strong>Keterangan:</strong> ${d.description || '-'}</div>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="fw-bold fs-8 text-danger mb-1">Nilai Sebelumnya (Old Values)</div>
                    <pre class="p-3 bg-light rounded border fs-9" style="max-height: 260px; overflow: auto;"></pre>
                </div>
                <div class="col-md-6">
                    <div class="fw-bold fs-8 text-success mb-1">Nilai Baru (New Values)</div>
                    <pre class="p-3 bg-light rounded border fs-9" style="max-height: 260px; overflow: auto;"></pre>
                </div>
            </div>
        `;
        const pres = body.querySelectorAll('pre');
        pres[0].textContent = oldJson;
        pres[1].textContent = newJson;
    } catch (e) {
        body.innerHTML = '<div class="alert alert-danger">Gagal memuat detail audit log.</div>';
    }
}
</script>
@endsection
