<?php

declare(strict_types=1);

namespace App\Modules\Servers;

use App\Enums\WorkspaceRole;
use App\Models\AuditEntry;
use App\Models\Server;
use App\Models\ServerCredential;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Servers\Jobs\CheckServerConnection;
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
            if (array_intersect(['address', 'ssh_port', 'ssh_user', 'ssh_host_key_fingerprint'], array_keys($input))) {
                $server->forceFill(['connection_check_id' => null, 'connection_check_status' => null, 'connection_check_message' => null, 'connection_checked_at' => null, 'docker_version' => null]);
            }
            $server->fill($input)->save();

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
            $server->forceFill(['connection_check_id' => null, 'connection_check_status' => null, 'connection_check_message' => null, 'connection_checked_at' => null, 'docker_version' => null])->save();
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

    public function checkConnection(User $user, string $uuid): Server
    {
        if (! $user->hasVerifiedEmail()) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($user, $uuid): Server {
            $server = $this->find($user, $uuid) ?? throw (new ModelNotFoundException)->setModel(Server::class);
            $workspace = $this->authorizedWorkspace($user, $server->workspace()->firstOrFail()->uuid);
            $server = $this->visible($user)->whereKey($server->getKey())->lockForUpdate()->firstOrFail();
            $checkId = (string) Str::uuid7();
            $server->forceFill(['connection_check_id' => $checkId, 'connection_check_status' => 'queued', 'connection_check_message' => null, 'connection_checked_at' => null, 'docker_version' => null])->save();
            AuditEntry::create([
                'workspace_id' => $workspace->getKey(), 'actor_id' => $user->getKey(),
                'action' => 'server.connection_check_requested', 'subject_type' => 'server',
                'subject_id' => $server->uuid, 'metadata' => [], 'occurred_at' => now(),
            ]);
            CheckServerConnection::dispatch($server->id, $user->id, $checkId)->afterCommit();

            return $server;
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
