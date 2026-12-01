<?php

declare(strict_types=1);

namespace App\Modules\Deployments\Actions;

use App\Enums\DeploymentStatus;
use App\Models\AuditEntry;
use App\Models\Deployment;
use App\Models\User;
use App\Modules\Deployments\Jobs\TransferDeploymentCompose;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RequestComposeTransfer
{
    public function handle(User $user, string $uuid): Deployment
    {
        return DB::transaction(function () use ($user, $uuid): Deployment {
            $deployment = Deployment::query()->where('uuid', $uuid)
                ->whereHas('workspace.memberships', fn ($query) => $query->where('user_id', $user->getKey()))
                ->lockForUpdate()->firstOrFail();
            $environment = $deployment->environment;
            if ($environment === null) {
                throw ValidationException::withMessages(['id' => 'The environment is unavailable.']);
            }
            Gate::forUser($user)->authorize('transferCompose', $environment);

            if ($deployment->status !== DeploymentStatus::Succeeded || $deployment->compose_yaml === null) {
                throw ValidationException::withMessages(['id' => 'A successful dry run with saved Compose is required.']);
            }
            if (in_array($deployment->compose_transfer_status, ['queued', 'running'], true)) {
                return $deployment;
            }

            $transferId = (string) Str::uuid7();
            $deployment->forceFill([
                'compose_transfer_id' => $transferId,
                'compose_transfer_status' => 'queued',
                'compose_transfer_message' => null,
            ])->save();
            $deployment->appendSystemLog('Compose transfer requested.');
            AuditEntry::create([
                'workspace_id' => $deployment->workspace_id,
                'actor_id' => $user->getKey(),
                'action' => 'deployment.compose_transfer_requested',
                'subject_type' => 'deployment',
                'subject_id' => $deployment->uuid,
                'metadata' => [],
                'occurred_at' => now(),
            ]);
            TransferDeploymentCompose::dispatch($deployment->getKey(), $user->getKey(), $transferId)->afterCommit();

            return $deployment;
        });
    }
}
