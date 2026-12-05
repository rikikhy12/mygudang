@extends('layouts.app')

@section('title', 'Print Builder Studio')
@section('page_title', 'Print Builder — Desain Template Cetakan Dokumen')

@section('styles')
<style>
    .pb-canvas-wrap {
        background: #e2e8f0;
        padding: 20px;
        border-radius: 10px;
        overflow: auto;
        min-height: 520px;
        display: flex;
        justify-content: center;
        align-items: flex-start;
    }
    .pb-paper {
        background: #ffffff;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.15);
        position: relative;
        box-sizing: border-box;
        user-select: none;
    }
    .pb-el {
        position: absolute;
        border: 1px dashed transparent;
        cursor: move;
        box-sizing: border-box;
        overflow: hidden;
    }
    .pb-el:hover {
        border-color: #93c5fd;
        background: rgba(37, 99, 235, 0.04);
    }
    .pb-el.selected {
        border: 1.5px solid #2563eb;
        background: rgba(37, 99, 235, 0.06);
        z-index: 20;
    }
    .pb-var-chip {
        display: inline-block;
        font-size: 11px;
        padding: 2px 7px;
        border-radius: 5px;
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
        cursor: pointer;
        margin: 2px;
        font-family: monospace;
    }
    .pb-var-chip:hover {
        background: #2563eb;
        color: #ffffff;
    }
</style>
@endsection

@section('content')
<div class="card card-flush shadow-sm mb-5">
    <div class="card-header py-3 flex-wrap gap-2">
        <div class="card-title d-flex align-items-center gap-3">
            <span class="symbol symbol-35px symbol-circle bg-light-primary text-primary d-inline-flex align-items-center justify-content-center">
                <i class="ki-outline ki-printer fs-4 text-primary"></i>
            </span>
            <div class="d-flex flex-column">
                <h4 class="fw-bold text-gray-900 m-0">Print Builder Studio</h4>
                <span class="text-muted fs-8 fw-semibold">Atur ukuran kertas (A4, Setengah A4, 1/3 A4), posisi elemen, font, dan variabel cetak secara visual</span>
            </div>
        </div>

        <div class="card-toolbar gap-2">
            <form method="GET" action="{{ route('print-builder.index') }}" class="d-flex align-items-center gap-2">
                <select name="doc" class="form-select form-select-sm" onchange="this.form.submit()" style="width: 210px;">
                    @foreach($docs as $k => $cfg)
                        <option value="{{ $k }}" {{ $docType === $k ? 'selected' : '' }}>{{ $cfg['label'] }}</option>
                    @endforeach
                </select>
                <select name="layout" class="form-select form-select-sm" onchange="this.form.submit()" style="width: 210px;">
                    @foreach($layouts as $ly)
                        <option value="{{ $ly->id }}" {{ $layout->id === $ly->id ? 'selected' : '' }}>
                            {{ $ly->name }} {{ $ly->is_active ? '★' : '' }}
                        </option>
                    @endforeach
                </select>
            </form>

            @if(! $layout->is_active)
                <form method="POST" action="{{ route('print-builder.activate', $layout->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-light-success fw-bold">Aktifkan</button>
                </form>
            @endif

            <form method="POST" action="{{ route('print-builder.toggle-link') }}">
                @csrf
                <input type="hidden" name="doc_type" value="{{ $docType }}" />
                <input type="hidden" name="linked" value="{{ $isModuleLinked ? '0' : '1' }}" />
                <button type="submit" class="btn btn-sm {{ $isModuleLinked ? 'btn-success' : 'btn-light-primary' }} fw-bold" title="Hubungkan ke tombol Cetak pada modul ini">
                    <i class="ki-outline ki-check-circle fs-5 me-1"></i>
                    {{ $isModuleLinked ? 'Terhubung ke Modul' : 'Hubungkan ke Modul' }}
                </button>
            </form>

            <button type="button" class="btn btn-sm btn-primary fw-bold" id="btnSaveLayout" onclick="saveLayout()">
                <i class="ki-outline ki-save-2 fs-5 me-1"></i> Simpan Layout
            </button>
        </div>
    </div>

    <div class="card-body">
        <div id="pbToast" class="alert alert-success d-none py-2 px-3 fs-8 mb-4"></div>

        <div class="row g-4">
            <!-- Left Panel: Paper & Add Elements -->
            <div class="col-lg-3">
                <div class="p-3 rounded-3 bg-light border mb-4">
                    <div class="fw-bold fs-7 mb-2 text-gray-900">Pengaturan Kertas &amp; Layout</div>
                    <div class="mb-2">
                        <label class="form-label fs-8">Nama Layout</label>
                        <input type="text" id="pbName" class="form-control form-control-sm" value="{{ $layout->name }}" />
                    </div>
                    <div class="mb-2">
                        <label class="form-label fs-8">Preset Ukuran Kertas</label>
                        <select id="pbPaperPreset" class="form-select form-select-sm" onchange="applyPaperPreset()">
                            <option value="HALF_A4" {{ $layout->paper_size === 'HALF_A4' ? 'selected' : '' }}>Setengah A4 (210 × 148 mm)</option>
                            <option value="THIRD_A4" {{ $layout->paper_size === 'THIRD_A4' ? 'selected' : '' }}>1/3 A4 Kas (210 × 98 mm)</option>
                            <option value="A4" {{ $layout->paper_size === 'A4' ? 'selected' : '' }}>A4 Penuh (210 × 297 mm)</option>
                            <option value="CUSTOM" {{ $layout->paper_size === 'CUSTOM' ? 'selected' : '' }}>Custom (mm)</option>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label fs-8">Lebar (mm)</label>
                            <input type="number" id="pbW" class="form-control form-control-sm" value="{{ $layout->page_width }}" onchange="renderCanvas()" />
                        </div>
                        <div class="col-6">
                            <label class="form-label fs-8">Tinggi (mm)</label>
                            <input type="number" id="pbH" class="form-control form-control-sm" value="{{ $layout->page_height }}" onchange="renderCanvas()" />
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fs-8">Font Dokumen</label>
                        <select id="pbFont" class="form-select form-select-sm" onchange="renderCanvas()">
                            @foreach($fonts as $fk => $fl)
                                <option value="{{ $fk }}" {{ $layout->font_family === $fk ? 'selected' : '' }}>{{ $fl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="d-flex gap-1 mt-3 flex-wrap">
                        <button type="button" class="btn btn-xs btn-light-primary fw-bold" onclick="addElement('text')">+ Teks</button>
                        <button type="button" class="btn btn-xs btn-light-info fw-bold" onclick="addElement('line')">+ Garis</button>
                        <button type="button" class="btn btn-xs btn-light-success fw-bold" onclick="addElement('image')">+ Logo</button>
                        <form method="POST" action="{{ route('print-builder.reset-default', $layout->id) }}" class="d-inline" onsubmit="return confirm('Reset layout ini ke standar?')">
                            @csrf
                            <button type="submit" class="btn btn-xs btn-light-warning fw-bold">Reset</button>
                        </form>
                    </div>
                </div>

                <!-- Sample Preview Selector -->
                <div class="p-3 rounded-3 bg-light border mb-4">
                    <div class="fw-bold fs-7 mb-2 text-gray-900">Preview Data Asli</div>
                    <select id="pbSampleSelect" class="form-select form-select-sm mb-2" onchange="loadSampleData()">
                        <option value="">-- Data Terbaru --</option>
                        @foreach($samples as $s)
                            <option value="{{ $s['id'] }}">{{ $s['label'] }}</option>
                        @endforeach
                    </select>
                    @if(count($samples) > 0)
                        <a id="btnOpenTestPrint" href="{{ route('print-builder.print', ['docType' => $docType, 'id' => $samples[0]['id'], 'layout' => $layout->id]) }}" target="_blank" class="btn btn-xs btn-primary w-100 fw-bold">
                            <i class="ki-outline ki-printer fs-6 me-1"></i> Test Cetak Dokumen
                        </a>
                    @endif
                </div>

                <!-- Variable Catalog -->
                <div class="p-3 rounded-3 bg-light border">
                    <div class="fw-bold fs-7 mb-2 text-gray-900">Variabel (Klik untuk Sisipkan)</div>
                    @foreach($catalog as $group => $vars)
                        <div class="fs-9 fw-bold text-muted text-uppercase mt-2 mb-1">{{ $group }}</div>
                        <div>
                            @foreach($vars as $token => $label)
                                <span class="pb-var-chip" onclick="insertToken('{{ $token }}')" title="{{ $label }}">{{ $token }}</span>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Center Canvas -->
            <div class="col-lg-6">
                <div class="pb-canvas-wrap">
                    <div id="pbPaper" class="pb-paper"></div>
                </div>
            </div>

            <!-- Right Panel: Element Inspector -->
            <div class="col-lg-3">
                <div class="p-3 rounded-3 bg-light border" id="pbInspector">
                    <div class="fw-bold fs-7 mb-2 text-gray-900">Properti Elemen Terpilih</div>
                    <div id="pbInspectorEmpty" class="text-muted fs-8">Klik salah satu elemen pada kanvas untuk mengedit posisi, teks, ukuran font, atau menghapusnya.</div>
                    <div id="pbInspectorFields" class="d-none">
                        <div class="row g-2 mb-2">
                            <div class="col-6"><label class="form-label fs-8">X (mm)</label><input type="number" step="1" id="propX" class="form-control form-control-sm" oninput="updateSelectedProp('x', parseFloat(this.value)||0)" /></div>
                            <div class="col-6"><label class="form-label fs-8">Y (mm)</label><input type="number" step="1" id="propY" class="form-control form-control-sm" oninput="updateSelectedProp('y', parseFloat(this.value)||0)" /></div>
                            <div class="col-6"><label class="form-label fs-8">Lebar (mm)</label><input type="number" step="1" id="propW" class="form-control form-control-sm" oninput="updateSelectedProp('w', parseFloat(this.value)||10)" /></div>
                            <div class="col-6"><label class="form-label fs-8">Tinggi (mm)</label><input type="number" step="1" id="propH" class="form-control form-control-sm" oninput="updateSelectedProp('h', parseFloat(this.value)||5)" /></div>
                        </div>
                        <div class="mb-2" id="propContentWrap">
                            <label class="form-label fs-8">Isi Teks / Variabel</label>
                            <textarea id="propContent" rows="3" class="form-control form-control-sm" oninput="updateSelectedProp('content', this.value)"></textarea>
                        </div>
                        <div class="row g-2 mb-2" id="propFontWrap">
                            <div class="col-4"><label class="form-label fs-8">Font (px)</label><input type="number" step="0.5" id="propFontSize" class="form-control form-control-sm" oninput="updateSelectedProp('fontSize', parseFloat(this.value)||9)" /></div>
                            <div class="col-4"><label class="form-label fs-8">Tebal</label>
                                <select id="propFontWeight" class="form-select form-select-sm" onchange="updateSelectedProp('fontWeight', this.value)">
                                    <option value="normal">Normal</option>
                                    <option value="bold">Bold</option>
                                </select>
                            </div>
                            <div class="col-4"><label class="form-label fs-8">Rata</label>
                                <select id="propAlign" class="form-select form-select-sm" onchange="updateSelectedProp('align', this.value)">
                                    <option value="left">Kiri</option>
                                    <option value="center">Tengah</option>
                                    <option value="right">Kanan</option>
                                </select>
                            </div>
                        </div>
                        <button type="button" class="btn btn-xs btn-light-danger w-100 fw-bold mt-2" onclick="deleteSelectedElement()">
                            <i class="ki-outline ki-trash fs-6 me-1"></i> Hapus Elemen
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
const MM_TO_PX = 2.8;
let elements = @json($layout->elements ?? []);
let selectedId = null;
let sampleCtx = {};
let sampleRows = [];

function interpolate(str) {
    return String(str || '').replace(/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/g, (_, k) => sampleCtx[k] ?? ('{{' + k + '}}'));
}

function applyPaperPreset() {
    const p = document.getElementById('pbPaperPreset').value;
    if (p === 'HALF_A4') { document.getElementById('pbW').value = 210; document.getElementById('pbH').value = 148; }
    else if (p === 'THIRD_A4') { document.getElementById('pbW').value = 210; document.getElementById('pbH').value = 98; }
    else if (p === 'A4') { document.getElementById('pbW').value = 210; document.getElementById('pbH').value = 297; }
    renderCanvas();
}

function renderCanvas() {
    const paper = document.getElementById('pbPaper');
    const w = parseFloat(document.getElementById('pbW').value) || 210;
    const h = parseFloat(document.getElementById('pbH').value) || 148;
    const font = document.getElementById('pbFont').value;

    paper.style.width = (w * MM_TO_PX) + 'px';
    paper.style.height = (h * MM_TO_PX) + 'px';
    paper.style.padding = (5 * MM_TO_PX) + 'px ' + (7 * MM_TO_PX) + 'px';
    paper.style.fontFamily = font;
    paper.innerHTML = '';

    elements.forEach((el) => {
        const div = document.createElement('div');
        div.className = 'pb-el' + (el.id === selectedId ? ' selected' : '');
        div.style.left = ((el.x + 7) * MM_TO_PX) + 'px';
        div.style.top = ((el.y + 5) * MM_TO_PX) + 'px';
        div.style.width = (el.w * MM_TO_PX) + 'px';
        div.style.height = (el.h * MM_TO_PX) + 'px';

        if (el.type === 'line') {
            div.style.borderTop = '1.5px solid ' + (el.color || '#0f172a');
        } else if (el.type === 'image') {
            const img = document.createElement('img');
            img.src = interpolate(el.src || '@{{company.logo_url}}');
            img.style.width = '100%';
            img.style.height = '100%';
            img.style.objectFit = 'contain';
            div.appendChild(img);
        } else if (el.type === 'table') {
            let html = '<table style="width:100%;border-collapse:collapse;font-size:' + ((el.fontSize || 9) * 0.85) + 'px;"><thead><tr>';
            (el.columns || []).forEach(c => {
                html += `<th style="border:1px solid #94a3b8;background:#f1f5f9;padding:2px 4px;text-align:${c.align || 'left'};width:${c.width || 'auto'}">${c.label}</th>`;
            });
            html += '</tr></thead><tbody>';
            const rowsToShow = sampleRows.length ? sampleRows.slice(0, 4) : [{}];
            rowsToShow.forEach((r) => {
                html += '<tr>';
                (el.columns || []).forEach(c => {
                    html += `<td style="border:1px solid #cbd5e1;padding:2px 4px;text-align:${c.align || 'left'}">${r[c.field] ?? '-'}</td>`;
                });
                html += '</tr>';
            });
            html += '</tbody></table>';
            div.innerHTML = html;
        } else {
            div.style.fontSize = ((el.fontSize || 9.5) * 0.9) + 'px';
            div.style.fontWeight = el.fontWeight || 'normal';
            div.style.textAlign = el.align || 'left';
            div.style.color = el.color || '#0f172a';
            div.style.whiteSpace = 'pre-line';
            div.textContent = interpolate(el.content || '');
        }

        div.addEventListener('mousedown', (e) => startDrag(e, el));
        paper.appendChild(div);
    });
}

function startDrag(e, el) {
    e.stopPropagation();
    selectElement(el.id);
    const startX = e.clientX;
    const startY = e.clientY;
    const origX = el.x;
    const origY = el.y;

    const onMove = (ev) => {
        el.x = Math.max(0, Math.round(origX + (ev.clientX - startX) / MM_TO_PX));
        el.y = Math.max(0, Math.round(origY + (ev.clientY - startY) / MM_TO_PX));
        syncInspector();
        renderCanvas();
    };
    const onUp = () => {
        document.removeEventListener('mousemove', onMove);
        document.removeEventListener('mouseup', onUp);
    };
    document.addEventListener('mousemove', onMove);
    document.addEventListener('mouseup', onUp);
}

function selectElement(id) {
    selectedId = id;
    syncInspector();
    renderCanvas();
}

function syncInspector() {
    const el = elements.find(x => x.id === selectedId);
    document.getElementById('pbInspectorEmpty').classList.toggle('d-none', !!el);
    document.getElementById('pbInspectorFields').classList.toggle('d-none', !el);
    if (!el) return;
    document.getElementById('propX').value = el.x;
    document.getElementById('propY').value = el.y;
    document.getElementById('propW').value = el.w;
    document.getElementById('propH').value = el.h;
    document.getElementById('propContentWrap').classList.toggle('d-none', el.type !== 'text');
    document.getElementById('propFontWrap').classList.toggle('d-none', el.type !== 'text' && el.type !== 'table');
    if (el.type === 'text') document.getElementById('propContent').value = el.content || '';
    document.getElementById('propFontSize').value = el.fontSize || 9.5;
    document.getElementById('propFontWeight').value = el.fontWeight || 'normal';
    document.getElementById('propAlign').value = el.align || 'left';
}

function updateSelectedProp(key, val) {
    const el = elements.find(x => x.id === selectedId);
    if (!el) return;
    el[key] = val;
    renderCanvas();
}

function addElement(type) {
    const id = 'el_' + Date.now();
    const base = { id, type, x: 5, y: 20, w: type === 'image' ? 16 : 60, h: type === 'line' ? 1 : (type === 'image' ? 16 : 8) };
    if (type === 'text') Object.assign(base, { content: 'Teks Baru', fontSize: 10, fontWeight: 'normal', align: 'left', color: '#0f172a' });
    if (type === 'image') Object.assign(base, { src: '@{{company.logo_url}}' });
    if (type === 'line') Object.assign(base, { w: 190, color: '#0f172a' });
    elements.push(base);
    selectElement(id);
}

function deleteSelectedElement() {
    if (!selectedId) return;
    elements = elements.filter(x => x.id !== selectedId);
    selectedId = null;
    syncInspector();
    renderCanvas();
}

function insertToken(token) {
    const el = elements.find(x => x.id === selectedId && x.type === 'text');
    if (!el) return;
    el.content = (el.content || '') + ' ' + token;
    syncInspector();
    renderCanvas();
}

async function loadSampleData() {
    const sampleId = document.getElementById('pbSampleSelect').value;
    const url = `{{ route('print-builder.sample-data') }}?doc={{ $docType }}` + (sampleId ? `&id=${sampleId}` : '');
    try {
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        const d = await res.json();
        sampleCtx = d.ctx || {};
        sampleRows = d.rows || [];
        const testBtn = document.getElementById('btnOpenTestPrint');
        if (testBtn && d.id) {
            testBtn.href = `{{ url('/print-builder/print/'.$docType) }}/${d.id}?layout={{ $layout->id }}`;
        }
        renderCanvas();
    } catch (e) {
        renderCanvas();
    }
}

async function saveLayout() {
    const btn = document.getElementById('btnSaveLayout');
    btn.disabled = true;
    const payload = {
        name: document.getElementById('pbName').value,
        paper_size: document.getElementById('pbPaperPreset').value,
        orientation: (parseFloat(document.getElementById('pbW').value) >= parseFloat(document.getElementById('pbH').value)) ? 'landscape' : 'portrait',
        page_width: parseFloat(document.getElementById('pbW').value) || 210,
        page_height: parseFloat(document.getElementById('pbH').value) || 148,
        margin_top: {{ $layout->margin_top }},
        margin_right: {{ $layout->margin_right }},
        margin_bottom: {{ $layout->margin_bottom }},
        margin_left: {{ $layout->margin_left }},
        font_family: document.getElementById('pbFont').value,
        elements: elements
    };
    try {
        const res = await fetch(`{{ route('print-builder.update', $layout->id) }}`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify(payload)
        });
        const d = await res.json();
        const toast = document.getElementById('pbToast');
        toast.textContent = d.message || 'Layout tersimpan.';
        toast.classList.remove('d-none');
        setTimeout(() => toast.classList.add('d-none'), 3500);
    } finally {
        btn.disabled = false;
    }
}

loadSampleData();
</script>
@endsection
