<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['environment_id', 'project_service_id', 'image', 'container_port', 'host_port', 'position'])]
class EnvironmentServiceConfiguration extends Model
{
    use HasUuidRouteKey;

    /** @return BelongsTo<ProjectService, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(ProjectService::class, 'project_service_id');
    }
}
