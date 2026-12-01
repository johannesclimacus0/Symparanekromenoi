<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\WorkspaceRole;
use App\Models\Environment;
use App\Models\Server;
use App\Models\User;

class EnvironmentPolicy
{
    public function viewServer(User $user, Environment $environment, Server $server): bool
    {
        $project = $environment->project;
        if ($project === null || $server->workspace_id !== $project->workspace_id) {
            return false;
        }

        $workspace = $project->workspace;

        if ($workspace === null) {
            return false;
        }

        if ($workspace->relationLoaded('memberships')) {
            return $workspace->memberships->contains('user_id', $user->getKey());
        }

        return $workspace->memberships()->where('user_id', $user->getKey())->exists();
    }

    public function requestDeploymentDryRun(User $user, Environment $environment): bool
    {
        $workspace = $environment->project?->workspace;

        return $workspace !== null && $user->hasVerifiedEmail()
            && $workspace->memberships()
                ->where('user_id', $user->id)
                ->whereIn('role', [
                    WorkspaceRole::Owner->value,
                    WorkspaceRole::Admin->value,
                    WorkspaceRole::Developer->value,
                ])->exists();
    }

    public function transferCompose(User $user, Environment $environment): bool
    {
        return $this->requestDeploymentDryRun($user, $environment);
    }
}
