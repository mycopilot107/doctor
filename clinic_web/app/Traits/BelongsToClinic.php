<?php

namespace App\Traits;

use App\Models\Clinic;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin Model
 */
trait BelongsToClinic
{
    public static function bootBelongsToClinic(): void
    {
        static::addGlobalScope('clinic', function (Builder $builder): void {
            $context = app(TenantContext::class);

            if ($context->has()) {
                $builder->where(
                    $builder->getModel()->qualifyColumn('clinic_id'),
                    $context->id(),
                );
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
}
