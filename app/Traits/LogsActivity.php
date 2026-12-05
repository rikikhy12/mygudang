<?php

namespace App\Traits;

use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Model;

trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function (Model $model): void {
            $module = property_exists($model, 'activityModule') ? $model->activityModule : class_basename($model);
            AuditLogService::log(
                $module,
                'CREATE',
                $model,
                "Menambahkan data {$module}",
                null,
                self::sanitizeAuditValues($model->getAttributes())
            );
        });

        static::updated(function (Model $model): void {
            $changes = $model->getChanges();
            unset($changes['updated_at'], $changes['remember_token']);
            if ($changes === []) {
                return;
            }

            $old = [];
            foreach (array_keys($changes) as $key) {
                $old[$key] = $model->getOriginal($key);
            }

            $module = property_exists($model, 'activityModule') ? $model->activityModule : class_basename($model);
            $action = (isset($changes['status']) && $changes['status'] === 'cancelled') ? 'CANCEL' : 'UPDATE';

            AuditLogService::log(
                $module,
                $action,
                $model,
                $action === 'CANCEL' ? "Membatalkan dokumen {$module}" : "Memperbarui data {$module}",
                self::sanitizeAuditValues($old),
                self::sanitizeAuditValues($changes)
            );
        });

        static::deleted(function (Model $model): void {
            $module = property_exists($model, 'activityModule') ? $model->activityModule : class_basename($model);
            AuditLogService::log(
                $module,
                'DELETE',
                $model,
                "Menghapus data {$module}",
                self::sanitizeAuditValues($model->getOriginal()),
                null
            );
        });
    }

    /**
     * Strip sensitive attributes such as passwords before storing in audit_logs.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected static function sanitizeAuditValues(array $values): array
    {
        unset($values['password'], $values['remember_token']);

        return $values;
    }
}
