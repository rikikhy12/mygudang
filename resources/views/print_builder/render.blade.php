<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Cetak {{ $docNo }} — {{ $layout->name }}</title>
    <link href="{{ asset('assets/css/gt-walsheim.css') }}" rel="stylesheet" type="text/css" />
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: {{ $layout->font_family ?: "'GT Walsheim Pro', sans-serif" }};
            background: #f1f5f9;
            color: #0f172a;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .pb-toolbar {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 10px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .pb-btn {
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #1e293b;
            text-decoration: none;
            cursor: pointer;
        }
        .pb-btn-primary {
            background: #2563eb;
            color: #ffffff;
            border-color: #2563eb;
        }
        .pb-sheet {
            width: {{ $layout->page_width }}mm;
            height: {{ $layout->page_height }}mm;
            background: #ffffff;
            margin: 16px auto;
            position: relative;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.12);
            overflow: hidden;
        }
        .pb-item {
            position: absolute;
            overflow: hidden;
            white-space: pre-line;
            line-height: 1.3;
        }
        .pb-table {
            width: 100%;
            border-collapse: collapse;
        }
        .pb-table th {
            background: #f1f5f9;
            border: 1px solid #94a3b8;
            padding: 1.2mm 2mm;
            font-weight: 700;
        }
        .pb-table td {
            border: 1px solid #cbd5e1;
            padding: 1.2mm 2mm;
        }
        @page {
            size: {{ $layout->page_width }}mm {{ $layout->page_height }}mm;
            margin: 0;
        }
        @media print {
            body { background: #ffffff; }
            .pb-toolbar { display: none !important; }
            .pb-sheet { margin: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="pb-toolbar">
        <div>
            <strong>{{ $layout->name }}</strong> &mdash; {{ $docNo }}
            ({{ $layout->page_width }}mm &times; {{ $layout->page_height }}mm)
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="javascript:window.history.back()" class="pb-btn">Kembali</a>
            <button type="button" onclick="window.print()" class="pb-btn pb-btn-primary">Cetak (Ctrl+P)</button>
        </div>
    </div>

    <div class="pb-sheet">
        @foreach(($layout->elements ?? []) as $el)
            @php
                $left = ($el['x'] ?? 0) + $layout->margin_left;
                $top = ($el['y'] ?? 0) + $layout->margin_top;
                $w = $el['w'] ?? 40;
                $h = $el['h'] ?? 8;
                $type = $el['type'] ?? 'text';
            @endphp

            @if($type === 'line')
                <div class="pb-item" style="left: {{ $left }}mm; top: {{ $top }}mm; width: {{ $w }}mm; height: 1px; border-top: 1.5px solid {{ $el['color'] ?? '#0f172a' }};"></div>
            @elseif($type === 'image')
                @php
                    $imgSrc = $builder->interpolate((string) ($el['src'] ?? ''), $ctx) ?: ($ctx['company.logo_url'] ?? '');
                @endphp
                <div class="pb-item" style="left: {{ $left }}mm; top: {{ $top }}mm; width: {{ $w }}mm; height: {{ $h }}mm;">
                    <img src="{{ $imgSrc }}" alt="Logo" style="width: 100%; height: 100%; object-fit: contain;" />
                </div>
            @elseif($type === 'nested_loop')
                @php
                    $cols = $el['columns'] ?? [];
                    $colSpan = max(1, count($cols));
                @endphp
                <div class="pb-item" style="left: {{ $left }}mm; top: {{ $top }}mm; width: {{ $w }}mm; max-height: {{ $h }}mm; font-size: {{ $el['fontSize'] ?? 8.5 }}px;">
                    <table class="pb-table">
                        <thead>
                            <tr>
                                @foreach($cols as $col)
                                    <th style="text-align: {{ $col['align'] ?? 'left' }}; width: {{ $col['width'] ?? 'auto' }};">{{ $col['label'] ?? '' }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(($nestedGroups ?? []) as $grp)
                                @php
                                    $lv1Ctx = $ctx;
                                    foreach (($grp['lv1'] ?? []) as $k => $v) {
                                        $lv1Ctx['lv1.'.$k] = (string) $v;
                                    }
                                @endphp
                                @if(! empty($el['lv1_header']))
                                    <tr>
                                        <td colspan="{{ $colSpan }}" style="background: #dbeafe; color: #1e3a8a; font-weight: 700;">
                                            {{ $builder->interpolate((string) $el['lv1_header'], $lv1Ctx) }}
                                        </td>
                                    </tr>
                                @endif
                                @foreach(($grp['children'] ?? []) as $child)
                                    @php
                                        $lv2Ctx = $lv1Ctx;
                                        foreach ($child as $k => $v) {
                                            if ($k !== 'items') {
                                                $lv2Ctx['lv2.'.$k] = (string) $v;
                                            }
                                        }
                                    @endphp
                                    @if(! empty($el['lv2_header']))
                                        <tr>
                                            <td colspan="{{ $colSpan }}" style="background: #f1f5f9; font-weight: 700;">
                                                {{ $builder->interpolate((string) $el['lv2_header'], $lv2Ctx) }}
                                            </td>
                                        </tr>
                                    @endif
                                    @foreach(($child['items'] ?? []) as $row)
                                        <tr>
                                            @foreach($cols as $col)
                                                <td style="text-align: {{ $col['align'] ?? 'left' }};">{{ $row[$col['field'] ?? ''] ?? '-' }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                    @if(! empty($el['lv2_footer']))
                                        <tr>
                                            <td colspan="{{ $colSpan }}" style="background: #f8fafc; font-weight: 700; text-align: right;">
                                                {{ $builder->interpolate((string) $el['lv2_footer'], $lv2Ctx) }}
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif($type === 'table')
                <div class="pb-item" style="left: {{ $left }}mm; top: {{ $top }}mm; width: {{ $w }}mm; max-height: {{ $h }}mm; font-size: {{ $el['fontSize'] ?? 9 }}px;">
                    <table class="pb-table">
                        <thead>
                            <tr>
                                @foreach(($el['columns'] ?? []) as $col)
                                    <th style="text-align: {{ $col['align'] ?? 'left' }}; width: {{ $col['width'] ?? 'auto' }};">{{ $col['label'] ?? '' }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    @foreach(($el['columns'] ?? []) as $col)
                                        <td style="text-align: {{ $col['align'] ?? 'left' }};">{{ $row[$col['field'] ?? ''] ?? '-' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="pb-item" style="left: {{ $left }}mm; top: {{ $top }}mm; width: {{ $w }}mm; height: {{ $h }}mm; font-size: {{ $el['fontSize'] ?? 9.5 }}px; font-weight: {{ $el['fontWeight'] ?? 'normal' }}; text-align: {{ $el['align'] ?? 'left' }}; color: {{ $el['color'] ?? '#0f172a' }};">{{ $builder->interpolate((string) ($el['content'] ?? ''), $ctx) }}</div>
            @endif
        @endforeach
    </div>
</body>
</html>
