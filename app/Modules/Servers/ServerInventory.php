<?php

declare(strict_types=1);

namespace App\Modules\Servers;

use App\Enums\WorkspaceRole;
use App\Models\AuditEntry;
use App\Models\Server;
use App\Models\ServerCredential;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ServerInventory
{
    /** @return Builder<Server> */
    public function visible(User $user): Builder
    {
        return Server::query()->whereIn('workspace_id', $user->workspaces()->select('workspaces.id'));
    }

    public function find(User $user, string $uuid): ?Server
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        return $this->visible($user)->where('uuid', $uuid)->first();
    }

    /** @param array{name: string, address: string, description?: string|null, ssh_port?: int, ssh_user?: string|null, ssh_host_key_fingerprint?: string|null} $input */
    public function create(User $user, string $workspaceUuid, array $input): Server
    {
        return DB::transaction(function () use ($user, $workspaceUuid, $input): Server {
            $workspace = $this->authorizedWorkspace($user, $workspaceUuid);

            return Server::create(['ssh_port' => 22, ...$input, 'workspace_id' => $workspace->getKey()]);
        });
    }

    /** @param array{name: string, address: string, description?: string|null, ssh_port?: int, ssh_user?: string|null, ssh_host_key_fingerprint?: string|null} $input */
    public function update(User $user, string $uuid, array $input): Server
    {
        return DB::transaction(function () use ($user, $uuid, $input): Server {
            $server = $this->find($user, $uuid) ?? throw (new ModelNotFoundException)->setModel(Server::class);
            $workspace = $server->workspace()->firstOrFail();
            $this->authorizedWorkspace($user, $workspace->uuid);
            $server = $this->visible($user)->whereKey($server->getKey())->lockForUpdate()->firstOrFail();
            $server->update($input);

            return $server;
        });
    }

    public function saveCredential(User $user, string $serverUuid, string $privateKey): ServerCredential
    {
        if (! $user->hasVerifiedEmail()) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($user, $serverUuid, $privateKey): ServerCredential {
            $server = $this->find($user, $serverUuid) ?? throw (new ModelNotFoundException)->setModel(Server::class);
            $workspace = $this->authorizedWorkspace($user, $server->workspace()->firstOrFail()->uuid);
            $server = $this->visible($user)->whereKey($server->getKey())->lockForUpdate()->firstOrFail();
            $credential = ServerCredential::query()->updateOrCreate(
                ['server_id' => $server->getKey()],
                ['private_key' => $privateKey],
            );
            AuditEntry::create([
                'workspace_id' => $workspace->getKey(),
                'actor_id' => $user->getKey(),
                'action' => 'server.credential_saved',
                'subject_type' => 'server',
                'subject_id' => $server->uuid,
                'metadata' => [],
                'occurred_at' => now(),
            ]);

            return $credential;
        });
    }

    public function delete(User $user, string $uuid): bool
    {
        return DB::transaction(function () use ($user, $uuid): bool {
            $server = $this->find($user, $uuid) ?? throw (new ModelNotFoundException)->setModel(Server::class);
            $workspace = $server->workspace()->firstOrFail();
            $this->authorizedWorkspace($user, $workspace->uuid);
            $server = $this->visible($user)->whereKey($server->getKey())->lockForUpdate()->firstOrFail();
            $server->delete();

            return true;
        });
    }

    private function authorizedWorkspace(User $user, string $uuid): Workspace
    {
        if (! Str::isUuid($uuid)) {
            throw (new ModelNotFoundException)->setModel(Workspace::class);
        }
        $workspace = Workspace::query()->where('uuid', $uuid)->whereIn('id', $user->workspaces()->select('workspaces.id'))->lockForUpdate()->firstOrFail();
        $member = $workspace->memberships()->where('user_id', $user->getKey())->firstOrFail();
        if (! in_array($member->role, [WorkspaceRole::Owner, WorkspaceRole::Admin], true)) {
            throw new AuthorizationException;
        }

        return $workspace;
    }
}
