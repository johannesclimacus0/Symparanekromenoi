<?php

declare(strict_types=1);

namespace App\GraphQL\Queries\Deployment;

use App\Models\Deployment;
use App\Modules\Deployments\Actions\BuildDeploymentCompose;

final readonly class DeploymentCompose
{
    public function __construct(private BuildDeploymentCompose $builder) {}

    public function __invoke(Deployment $deployment): string
    {
        return $deployment->compose_yaml ?? $this->builder->handle($deployment);
    }
}
