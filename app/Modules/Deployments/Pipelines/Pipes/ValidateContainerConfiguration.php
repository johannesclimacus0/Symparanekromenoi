<?php

declare(strict_types=1);

namespace App\Modules\Deployments\Pipelines\Pipes;

use App\Models\Deployment;
use App\Modules\Deployments\Exceptions\DeploymentValidationException;
use Closure;
use Illuminate\Support\Facades\Validator;

final class ValidateContainerConfiguration
{
    /** @param Closure(Deployment): Deployment $next */
    public function handle(Deployment $deployment, Closure $next): Deployment
    {
        $validator = Validator::make($deployment->snapshot, [
            'container.image' => 'required|string|max:255',
            'container.host_port' => 'required|integer|between:1,65535',
            'container.container_port' => 'required|integer|between:1,65535',
        ]);

        if ($validator->fails()) {
            throw new DeploymentValidationException(
                'invalid_container_configuration',
                $validator->errors()->first(),
            );
        }

        return $next($deployment);
    }
}
