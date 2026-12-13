<?php

namespace App\Traits;

use App\Models\Clinic;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For catalog tables where clinic_id is nullable: a NULL clinic_id marks a
 * global (platform-wide) row that every clinic can read. When a tenant is
 * active, queries return the clinic's own rows plus the global ones.
 *
 * @mixin Model
 */
trait BelongsToClinicOrGlobal
{
    public static function bootBelongsToClinicOrGlobal(): void
    {
        static::addGlobalScope('clinic', function (Builder $builder): void {
            $context = app(TenantContext::class);

            if ($context->has()) {
                $column = $builder->getModel()->qualifyColumn('clinic_id');

                $builder->where(function (Builder $query) use ($column, $context): void {
                    $query->where($column, $context->id())->orWhereNull($column);
                });
            }
        });

        static::creating(function (Model $model): void {
            if (empty($model->clinic_id)) {
                $context = app(TenantContext::class);

                if ($context->has()) {
                    $model->clinic_id = $context->id();
                }
            }
        });
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function isGlobal(): bool
    {
        return $this->clinic_id === null;
    }
}
