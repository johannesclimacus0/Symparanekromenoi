<?php

declare(strict_types=1);

namespace App\Modules\Deployments\Jobs;

use App\Models\Deployment;
use App\Models\User;
use App\Modules\Servers\Remote\RemoteTransferException;
use App\Modules\Servers\Remote\TransferCompose;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

final class TransferDeploymentCompose implements ShouldQueue
{
    use Queueable;

    public int $timeout = 45;

    public int $tries = 1;

    public function __construct(private int $deploymentId, private int $userId, private string $transferId) {}

    public function handle(TransferCompose $transfer): void
    {
        $deployment = DB::transaction(function (): ?Deployment {
            $deployment = Deployment::query()->whereKey($this->deploymentId)->lockForUpdate()->first();
            if (! $deployment || $deployment->compose_transfer_id !== $this->transferId || $deployment->compose_transfer_status !== 'queued') {
                return null;
            }
            $deployment->forceFill(['compose_transfer_status' => 'running'])->save();

            return $deployment;
        });
        if ($deployment === null) {
            return;
        }

        try {
            $user = User::query()->find($this->userId);
            $environment = $deployment->environment;
            $server = $deployment->server;
            $workspace = $deployment->workspace;
            $project = $environment?->project;
            $snapshot = $deployment->snapshot;
            if (! $user || ! $environment || ! $server || ! $workspace || ! $project
                || Gate::forUser($user)->denies('transferCompose', $environment)
                || $project->workspace_id !== $deployment->workspace_id
                || $server->workspace_id !== $deployment->workspace_id
                || $environment->server_id !== $server->getKey()
                || ($snapshot['server']['uuid'] ?? null) !== $server->uuid
                || ($snapshot['server']['address'] ?? null) !== $server->address
                || $deployment->compose_yaml === null) {
                $this->finish('failed', 'Deployment access or target is no longer available.');

                return;
            }

            $transfer->handle($server, $workspace->uuid, $deployment->uuid, $deployment->compose_yaml);
            $this->finish('succeeded', 'Compose file transferred.');
        } catch (RemoteTransferException $exception) {
            $this->finish('failed', $exception->getMessage());
        } catch (Throwable $exception) {
            $this->finish('failed', 'Compose transfer failed. Check the SSH connection and server permissions.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->finish('failed', 'Compose transfer worker failed.');
    }

    private function finish(string $status, string $message): void
    {
        DB::transaction(function () use ($status, $message): void {
            $deployment = Deployment::query()->whereKey($this->deploymentId)->lockForUpdate()->first();
            if (! $deployment || $deployment->compose_transfer_id !== $this->transferId
                || ! in_array($deployment->compose_transfer_status, ['queued', 'running'], true)) {
                return;
            }
            $deployment->forceFill(['compose_transfer_status' => $status, 'compose_transfer_message' => $message])->save();
            $deployment->appendSystemLog($message);
        });
    }
}
