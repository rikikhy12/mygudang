<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AuditLogService
{
    public static function log(
        string $module,
        string $action,
        ?Model $model = null,
        ?string $description = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $referenceNo = null
    ): void {
        try {
            if (! Schema::hasTable('audit_logs')) {
                return;
            }

            $req = app()->runningInConsole() ? null : request();
            $user = auth()->user();
            $ua = $req?->userAgent() ?: 'CLI / Local';
            $ip = self::resolveIp($req);

            $ref = $referenceNo;
            if ($ref === null && $model !== null) {
                foreach (['invoice_number', 'grn_number', 'do_number', 'so_number', 'po_number', 'transaction_number', 'journal_number', 'code', 'key', 'email', 'name'] as $attr) {
                    if (! empty($model->{$attr})) {
                        $ref = (string) $model->{$attr};
                        break;
                    }
                }
            }

            AuditLog::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'System',
                'module' => $module,
                'action' => strtoupper($action),
                'model_type' => $model ? get_class($model) : null,
                'model_id' => $model?->getKey(),
                'reference_no' => $ref,
                'description' => $description,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'ip_address' => $ip,
                'computer_name' => self::parseDeviceFromUserAgent($ua),
                'user_agent' => $ua,
            ]);
        } catch (\Throwable) {
            // Never break operational transactions if audit logging fails
        }
    }

    public static function parseDeviceFromUserAgent(?string $ua): string
    {
        if (! $ua || $ua === 'CLI / Local') {
            return 'CLI / Server';
        }

        $os = 'Unknown OS';
        if (stripos($ua, 'Windows') !== false) {
            $os = 'Windows';
        } elseif (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS') !== false) {
            $os = 'macOS';
        } elseif (stripos($ua, 'Android') !== false) {
            $os = 'Android';
        } elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) {
            $os = 'iOS';
        } elseif (stripos($ua, 'Linux') !== false) {
            $os = 'Linux';
        }

        $browser = 'Browser';
        if (stripos($ua, 'Edg/') !== false) {
            $browser = 'Edge';
        } elseif (stripos($ua, 'Chrome/') !== false) {
            $browser = 'Chrome';
        } elseif (stripos($ua, 'Firefox/') !== false) {
            $browser = 'Firefox';
        } elseif (stripos($ua, 'Safari/') !== false) {
            $browser = 'Safari';
        }

        return "{$os} / {$browser}";
    }

    private static function resolveIp(?Request $req): string
    {
        if (! $req) {
            return '127.0.0.1';
        }

        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $header) {
            $val = $req->server($header);
            if (! empty($val)) {
                $first = trim(explode(',', (string) $val)[0]);
                if (filter_var($first, FILTER_VALIDATE_IP)) {
                    return $first;
                }
            }
        }

        return $req->ip() ?: '127.0.0.1';
    }
}
