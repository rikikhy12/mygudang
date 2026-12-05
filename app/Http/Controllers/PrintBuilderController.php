<?php

namespace App\Http\Controllers;

use App\Models\PrintLayout;
use App\Services\PrintBuilderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class PrintBuilderController extends Controller implements HasMiddleware
{
    public function __construct(protected PrintBuilderService $builder) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:view_system_print_builder', only: ['index', 'sampleData']),
            new Middleware('permission:create_system_print_builder', only: ['store']),
            new Middleware('permission:edit_system_print_builder', only: ['update', 'activate', 'toggleModuleLink', 'resetDefault']),
            new Middleware('permission:delete_system_print_builder', only: ['destroy']),
        ];
    }

    protected function resolveDocType(?string $docType): string
    {
        $docType = (string) ($docType ?: 'sales_invoice');

        return array_key_exists($docType, PrintBuilderService::DOCS) ? $docType : 'sales_invoice';
    }

    public function index(Request $request): View
    {
        $docType = $this->resolveDocType($request->input('doc', 'sales_invoice'));

        $layouts = PrintLayout::where('doc_type', $docType)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        if ($layouts->isEmpty()) {
            $layout = PrintLayout::create(array_merge(
                $this->builder->defaultLayoutAttributes($docType),
                ['is_active' => true, 'created_by' => auth()->id()]
            ));
            $layouts = collect([$layout]);
        }

        $layout = $request->filled('layout')
            ? ($layouts->firstWhere('id', (int) $request->input('layout')) ?? $layouts->first())
            : $layouts->first();

        return view('print_builder.index', [
            'docs' => PrintBuilderService::DOCS,
            'docType' => $docType,
            'layouts' => $layouts,
            'layout' => $layout,
            'catalog' => $this->builder->variableCatalog($docType),
            'schemaMeta' => $this->builder->schemaMetadata($docType),
            'samples' => $this->builder->sampleRecords($docType),
            'isModuleLinked' => PrintBuilderService::isModuleLinked($docType),
            'fonts' => PrintBuilderService::FONTS,
        ]);
    }

    public function sampleData(Request $request): JsonResponse
    {
        $docType = $this->resolveDocType($request->input('doc', 'sales_invoice'));
        $cfg = PrintBuilderService::DOCS[$docType];
        $record = $request->filled('id')
            ? $cfg['model']::find($request->input('id'))
            : $cfg['model']::latest('id')->first();

        [$ctx, $rows] = $this->builder->buildContext($docType, $record);
        $nestedGroups = $this->builder->buildNestedGroups($docType, $record, $ctx, $rows);

        return response()->json([
            'id' => $record?->id,
            'ctx' => $ctx,
            'rows' => array_slice($rows, 0, 12),
            'nested_groups' => $nestedGroups,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $docType = $this->resolveDocType($request->input('doc_type', 'sales_invoice'));
        $isBlank = $request->boolean('blank');

        if ($request->filled('copy_from')) {
            $src = PrintLayout::findOrFail($request->input('copy_from'));
            $layout = $src->replicate(['is_active']);
            $layout->doc_type = $docType;
            $layout->name = $request->input('name') ?: ($src->name.' (Salinan)');
            $layout->is_active = false;
            $layout->created_by = auth()->id();
            $layout->save();
        } else {
            $attrs = $this->builder->defaultLayoutAttributes($docType, $isBlank);
            if ($request->filled('name')) {
                $attrs['name'] = (string) $request->input('name');
            }
            $attrs['created_by'] = auth()->id();
            $layout = PrintLayout::create($attrs);
        }

        return redirect()
            ->route('print-builder.index', ['doc' => $docType, 'layout' => $layout->id])
            ->with('success', 'Layout cetakan baru berhasil dibuat.');
    }

    public function update(Request $request, PrintLayout $layout): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'paper_size' => ['nullable', 'string', 'max:30'],
            'orientation' => ['nullable', 'string', 'max:20'],
            'page_width' => ['required', 'numeric', 'min:50', 'max:600'],
            'page_height' => ['required', 'numeric', 'min:50', 'max:900'],
            'margin_top' => ['required', 'numeric', 'min:0', 'max:50'],
            'margin_right' => ['required', 'numeric', 'min:0', 'max:50'],
            'margin_bottom' => ['required', 'numeric', 'min:0', 'max:50'],
            'margin_left' => ['required', 'numeric', 'min:0', 'max:50'],
            'font_family' => ['nullable', 'string', 'max:150'],
            'elements' => ['present', 'array'],
        ]);

        $layout->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Layout "'.$layout->name.'" berhasil disimpan.',
            'updated_at' => $layout->updated_at->format('d/m/Y H:i:s'),
        ]);
    }

    public function activate(PrintLayout $layout): RedirectResponse
    {
        PrintLayout::where('doc_type', $layout->doc_type)->update(['is_active' => false]);
        $layout->update(['is_active' => true]);

        return redirect()
            ->route('print-builder.index', ['doc' => $layout->doc_type, 'layout' => $layout->id])
            ->with('success', 'Layout "'.$layout->name.'" diaktifkan.');
    }

    public function toggleModuleLink(Request $request): RedirectResponse
    {
        $docType = $this->resolveDocType($request->input('doc_type', 'sales_invoice'));
        $linked = $request->boolean('linked');
        PrintBuilderService::setModuleLinked($docType, $linked);

        return back()->with('success', $linked
            ? 'Tombol Cetak modul '.PrintBuilderService::DOCS[$docType]['label'].' sekarang otomatis menggunakan Print Builder.'
            : 'Tombol Cetak modul '.PrintBuilderService::DOCS[$docType]['label'].' dikembalikan ke template standar.');
    }

    public function resetDefault(PrintLayout $layout): RedirectResponse
    {
        $attrs = $this->builder->defaultLayoutAttributes($layout->doc_type);
        unset($attrs['name'], $attrs['is_active']);
        $layout->update($attrs);

        return redirect()
            ->route('print-builder.index', ['doc' => $layout->doc_type, 'layout' => $layout->id])
            ->with('success', 'Layout dikembalikan ke desain standar.');
    }

    public function destroy(PrintLayout $layout): RedirectResponse
    {
        $docType = $layout->doc_type;
        if (PrintLayout::where('doc_type', $docType)->count() <= 1) {
            return back()->with('error', 'Minimal harus ada 1 layout untuk modul ini.');
        }

        $wasActive = $layout->is_active;
        $layout->delete();
        if ($wasActive) {
            PrintLayout::where('doc_type', $docType)->latest('id')->first()?->update(['is_active' => true]);
        }

        return redirect()->route('print-builder.index', ['doc' => $docType])->with('success', 'Layout berhasil dihapus.');
    }

    public function print(Request $request, string $docType, int $id): View
    {
        $docType = $this->resolveDocType($docType);
        $record = $this->builder->findRecord($docType, $id);

        $layout = $request->filled('layout')
            ? PrintLayout::where('doc_type', $docType)->findOrFail($request->input('layout'))
            : (PrintLayout::activeFor($docType) ?? new PrintLayout($this->builder->defaultLayoutAttributes($docType)));

        [$ctx, $rows] = $this->builder->buildContext($docType, $record);
        $nestedGroups = $this->builder->buildNestedGroups($docType, $record, $ctx, $rows);

        return view('print_builder.render', [
            'layout' => $layout,
            'ctx' => $ctx,
            'rows' => $rows,
            'nestedGroups' => $nestedGroups,
            'builder' => $this->builder,
            'docType' => $docType,
            'docNo' => $ctx['doc.number'] ?? ('#'.$id),
        ]);
    }
}
