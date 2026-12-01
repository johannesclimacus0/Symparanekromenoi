<?php

declare(strict_types=1);

namespace App\Modules\Deployments\Pipelines\Pipes;

use App\Enums\DeploymentStatus;
use App\Models\Deployment;
use App\Modules\Deployments\Actions\BuildDeploymentCompose;
use App\Modules\Deployments\Exceptions\DeploymentValidationException;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class GenerateCompose
{
    public function __construct(private BuildDeploymentCompose $builder) {}

    /** @param Closure(Deployment): Deployment $next */
    public function handle(Deployment $deployment, Closure $next): Deployment
    {
        try {
            $compose = $deployment->compose_yaml ?? $this->builder->handle($deployment);
        } catch (ValidationException $exception) {
            throw new DeploymentValidationException('invalid_compose_configuration', $exception->validator->errors()->first());
        }

        DB::transaction(function () use ($deployment, $compose): void {
            $current = Deployment::query()->whereKey($deployment->getKey())->lockForUpdate()->firstOrFail();

            if ($current->status !== DeploymentStatus::Running || $current->compose_yaml !== null) {
                return;
            }

            $current->forceFill(['compose_yaml' => $compose])->save();
            $current->appendSystemLog('Compose configuration generated.');
        });

        return $next($deployment);
    }
}
