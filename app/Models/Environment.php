<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasUuidRouteKey;
use Database\Factories\EnvironmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property list<array{name: string, image: string|null, container_port: int|null, host_port: int|null}>|null $containers
 * @property-read Project|null $project
 * @property-read Server|null $server
 *
 * @method static \Database\Factories\EnvironmentFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Environment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Environment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Environment onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Environment query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Environment withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Environment withoutTrashed()
 *
 * @mixin \Eloquent
 */
#[Fillable(['project_id', 'server_id', 'name', 'description', 'image', 'container_port', 'host_port', 'containers'])]
class Environment extends Model
{
    /** @use HasFactory<EnvironmentFactory> */
    use HasFactory, HasUuidRouteKey, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['containers' => 'array'];
    }

    /** @return HasMany<EnvironmentServiceConfiguration, $this> */
    public function serviceConfigurations(): HasMany
    {
        return $this->hasMany(EnvironmentServiceConfiguration::class)->orderBy('position');
    }

    /** @return list<array{id: string, name: string, image: string|null, container_port: int|null, host_port: int|null}> */
    public function containerConfigurations(): array
    {
        return array_values($this->serviceConfigurations->map(static fn (EnvironmentServiceConfiguration $config): array => [
            'id' => $config->service->uuid,
            'name' => $config->service->name,
            'image' => $config->image,
            'container_port' => $config->container_port,
            'host_port' => $config->host_port,
        ])->all());
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
