<?php

declare(strict_types=1);

namespace App\Modules\Projects;

use App\Models\Environment;
use App\Models\EnvironmentServiceConfiguration;
use App\Models\Project;
use App\Models\ProjectService;
use App\Models\User;
use App\Modules\Servers\ServerInventory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class EnvironmentManagement
{
    public function __construct(private ProjectManagement $projects, private ServerInventory $servers) {}

    /** @return Builder<Environment> */
    public function visible(User $user): Builder
    {
        return Environment::query()->whereHas('project', fn ($query) => $query->whereIn('workspace_id', $user->workspaces()->select('workspaces.id')));
    }

    public function find(User $user, string $uuid): ?Environment
    {
        return Str::isUuid($uuid) ? $this->visible($user)->where('uuid', $uuid)->first() : null;
    }

    /** @param array{name: string, serverId?: string|null, description?: string|null, image?: string|null, containerPort?: int|null, hostPort?: int|null, containers?: list<array{name: string, image?: string|null, containerPort?: int|null, hostPort?: int|null, id?: string|null}>} $input */
    public function create(User $user, string $projectUuid, array $input): Environment
    {
        return DB::transaction(function () use ($user, $projectUuid, $input): Environment {
            $project = $this->projects->find($user, $projectUuid) ?? throw (new ModelNotFoundException)->setModel(Project::class);
            $workspace = $this->projects->workspace($user, $project->workspace()->firstOrFail()->uuid);
            $project = $this->projects->visible($user)->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $serverId = $this->serverId($user, $input['serverId'] ?? null, $workspace->getKey());
            $this->validateName($project, $input['name']);

            $containers = array_key_exists('containers', $input) ? $this->containers($input['containers']) : null;
            $first = $containers[0] ?? null;

            $environment = Environment::create([
                'project_id' => $project->getKey(),
                'server_id' => $serverId,
                'name' => $input['name'],
                'description' => $input['description'] ?? null,
                'image' => $first['image'] ?? $input['image'] ?? null,
                'container_port' => $first['container_port'] ?? $input['containerPort'] ?? null,
                'host_port' => $first['host_port'] ?? $input['hostPort'] ?? null,
                'containers' => $containers,
            ]);

            $this->syncServices($environment, $containers ?? ($environment->image !== null || $environment->container_port !== null || $environment->host_port !== null ? [[
                'name' => 'app', 'image' => $environment->image,
                'container_port' => $environment->container_port, 'host_port' => $environment->host_port,
            ]] : []));

            return $environment;
        });
    }

    /** @param array{name: string, serverId?: string|null, description?: string|null, image?: string|null, containerPort?: int|null, hostPort?: int|null, containers?: list<array{name: string, image?: string|null, containerPort?: int|null, hostPort?: int|null, id?: string|null}>} $input */
    public function update(User $user, string $uuid, array $input): Environment
    {
        return DB::transaction(function () use ($user, $uuid, $input): Environment {
            $environment = $this->find($user, $uuid) ?? throw (new ModelNotFoundException)->setModel(Environment::class);
            $project = $environment->project()->firstOrFail();
            $workspace = $this->projects->workspace($user, $project->workspace()->firstOrFail()->uuid);
            $project = $this->projects->visible($user)->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $environment = $this->visible($user)->whereKey($environment->getKey())->lockForUpdate()->firstOrFail();
            $this->validateName($project, $input['name'], $environment->getKey());
            $changes = ['name' => $input['name']];
            if (array_key_exists('serverId', $input)) {
                $changes['server_id'] = $this->serverId($user, $input['serverId'], $workspace->getKey());
            }
            if (array_key_exists('description', $input)) {
                $changes['description'] = $input['description'];
            }
            if (array_key_exists('image', $input)) {
                $changes['image'] = $input['image'];
            }
            if (array_key_exists('containerPort', $input)) {
                $changes['container_port'] = $input['containerPort'];
            }
            if (array_key_exists('hostPort', $input)) {
                $changes['host_port'] = $input['hostPort'];
            }
            if (array_key_exists('containers', $input)) {
                $changes['containers'] = $this->containers($input['containers']);
                $first = $changes['containers'][0] ?? null;
                $changes['image'] = $first['image'] ?? null;
                $changes['container_port'] = $first['container_port'] ?? null;
                $changes['host_port'] = $first['host_port'] ?? null;
            } elseif (array_key_exists('image', $input) || array_key_exists('containerPort', $input) || array_key_exists('hostPort', $input)) {
                $containers = $environment->containerConfigurations();
                $first = $containers[0] ?? ['name' => 'app', 'image' => null, 'container_port' => null, 'host_port' => null];
                $first['image'] = $changes['image'] ?? (array_key_exists('image', $changes) ? null : $first['image']);
                $first['container_port'] = $changes['container_port'] ?? (array_key_exists('container_port', $changes) ? null : $first['container_port']);
                $first['host_port'] = $changes['host_port'] ?? (array_key_exists('host_port', $changes) ? null : $first['host_port']);
                $containers[0] = $first;
                $changes['containers'] = $containers;
            }
            $environment->update($changes);
            if (array_key_exists('containers', $changes)) {
                $this->syncServices($environment, $changes['containers']);
            }

            return $environment;
        });
    }

    /**
     * @param  list<array{name: string, image?: string|null, containerPort?: int|null, hostPort?: int|null, id?: string|null}>  $containers
     * @return list<array{id: string|null, name: string, image: string|null, container_port: int|null, host_port: int|null}>
     */
    private function containers(array $containers): array
    {
        return array_map(static fn (array $container): array => [
            'id' => $container['id'] ?? null,
            'name' => $container['name'],
            'image' => $container['image'] ?? null,
            'container_port' => $container['containerPort'] ?? null,
            'host_port' => $container['hostPort'] ?? null,
        ], $containers);
    }

    /** @param list<array{id?: string|null, name: string, image: string|null, container_port: int|null, host_port: int|null}> $containers */
    private function syncServices(Environment $environment, array $containers): void
    {
        $ids = [];
        foreach ($containers as $position => $container) {
            $service = isset($container['id'])
                ? ProjectService::query()->where('project_id', $environment->project_id)->where('uuid', $container['id'])->first()
                : ProjectService::query()->where('project_id', $environment->project_id)->where('name', $container['name'])->first();

            if (isset($container['id']) && $service === null) {
                throw ValidationException::withMessages(['containers' => 'The selected service is invalid.']);
            }
            if ($service === null) {
                $service = ProjectService::create(['project_id' => $environment->project_id, 'name' => $container['name']]);
            } elseif ($service->name !== $container['name']) {
                if (ProjectService::query()->where('project_id', $environment->project_id)->where('name', $container['name'])->whereKeyNot($service->getKey())->exists()) {
                    throw ValidationException::withMessages(['containers' => 'A service with this name already exists.']);
                }
                $service->update(['name' => $container['name']]);
            }

            if (in_array($service->getKey(), $ids, true)) {
                throw ValidationException::withMessages(['containers' => 'A service can only be configured once per environment.']);
            }
            $ids[] = $service->getKey();
            EnvironmentServiceConfiguration::query()->updateOrCreate(
                ['environment_id' => $environment->getKey(), 'project_service_id' => $service->getKey()],
                ['image' => $container['image'], 'container_port' => $container['container_port'], 'host_port' => $container['host_port'], 'position' => $position],
            );
        }
        $environment->serviceConfigurations()->whereNotIn('project_service_id', $ids)->delete();
        $environment->unsetRelation('serviceConfigurations');
    }

    public function delete(User $user, string $uuid): bool
    {
        return DB::transaction(function () use ($user, $uuid): bool {
            $environment = $this->find($user, $uuid) ?? throw (new ModelNotFoundException)->setModel(Environment::class);
            $this->projects->workspace($user, $environment->project()->firstOrFail()->workspace()->firstOrFail()->uuid);
            $environment = $this->visible($user)->whereKey($environment->getKey())->lockForUpdate()->firstOrFail();
            $environment->delete();

            return true;
        });
    }

    private function serverId(User $user, ?string $uuid, int $workspaceId): ?int
    {
        if ($uuid === null) {
            return null;
        }
        if (! Str::isUuid($uuid)) {
            throw ValidationException::withMessages(['serverId' => 'The selected server is invalid.']);
        }
        $server = $this->servers->find($user, $uuid);
        if (! $server || $server->workspace_id !== $workspaceId) {
            throw ValidationException::withMessages(['serverId' => 'The selected server is invalid.']);
        }

        return $server->getKey();
    }

    private function validateName(Project $project, string $name, ?int $except = null): void
    {
        $query = Environment::withTrashed()->where('project_id', $project->getKey())->where('name', $name);
        if ($except !== null) {
            $query->whereKeyNot($except);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['name' => 'The name has already been taken.']);
        }
    }
}
