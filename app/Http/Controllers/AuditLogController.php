<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class AuditLogController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view_system_audit_logs', only: ['index', 'show']),
        ];
    }

    public function index(Request $request): View
    {
        $query = AuditLog::with('user')->latest('id');

        if ($request->filled('action')) {
            $query->where('action', $request->string('action')->toString());
        }

        if ($request->filled('module')) {
            $query->where('module', $request->string('module')->toString());
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->string('date_from')->toString());
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->string('date_to')->toString());
        }

        if ($request->filled('search')) {
            $s = $request->string('search')->toString();
            $query->where(function ($q) use ($s) {
                $q->where('reference_no', 'like', "%{$s}%")
                    ->orWhere('description', 'like', "%{$s}%")
                    ->orWhere('user_name', 'like', "%{$s}%")
                    ->orWhere('ip_address', 'like', "%{$s}%")
                    ->orWhere('computer_name', 'like', "%{$s}%");
            });
        }

        $logs = $query->paginate(25)->withQueryString();
        $users = User::orderBy('name')->get(['id', 'name', 'email']);
        $modules = AuditLog::select('module')->distinct()->orderBy('module')->pluck('module');
        $dbActions = AuditLog::select('action')->distinct()->orderBy('action')->pluck('action')->all();
        $actions = array_values(array_unique(array_merge(
            ['LOGIN', 'LOGOUT', 'CREATE', 'UPDATE', 'DELETE', 'CANCEL'],
            $dbActions
        )));

        return view('audit_logs.index', compact('logs', 'users', 'modules', 'actions'));
    }

    public function show(AuditLog $auditLog): JsonResponse
    {
        return response()->json([
            'id' => $auditLog->id,
            'user' => $auditLog->user_name,
            'action' => $auditLog->action,
            'module' => $auditLog->module,
            'reference_no' => $auditLog->reference_no,
            'description' => $auditLog->description,
            'created_at' => $auditLog->created_at?->format('d/m/Y H:i:s'),
            'ip_address' => $auditLog->ip_address,
            'computer_name' => $auditLog->computer_name ?: AuditLogService::parseDeviceFromUserAgent($auditLog->user_agent),
            'user_agent' => $auditLog->user_agent,
            'old_values' => $auditLog->old_values,
            'new_values' => $auditLog->new_values,
        ]);
    }
}
