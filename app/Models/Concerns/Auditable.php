<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes an audit_logs row whenever the model is created, updated or deleted.
 * Secrets (passwords, tokens) are never stored.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => $model->writeAudit('created', [], $model->auditableValues($model->getAttributes())));

        static::updated(function (Model $model) {
            $changes = $model->auditableValues($model->getChanges());
            unset($changes['updated_at']);
            if ($changes === []) {
                return;
            }
            $old = array_intersect_key($model->auditableValues($model->getOriginal()), $changes);
            $model->writeAudit('updated', $old, $changes);
        });

        static::deleted(fn (Model $model) => $model->writeAudit('deleted', $model->auditableValues($model->getOriginal()), []));
    }

    protected function auditableValues(array $values): array
    {
        $hidden = array_merge(['password', 'remember_token', 'created_at', 'last_login_at'], $this->auditExclude ?? []);

        return array_diff_key($values, array_flip($hidden));
    }

    protected function writeAudit(string $event, array $old, array $new): void
    {
        AuditLog::record($event, $this, $old, $new);
    }
}
