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
        $snapshot = $deployment->snapshot;
        $containers = $snapshot['containers'] ?? (isset($snapshot['container']) ? [$snapshot['container']] : []);
        $validator = Validator::make(['containers' => $containers], [
            'containers' => 'required|array|min:1',
            'containers.*.image' => 'required|string|max:255',
            'containers.*.host_port' => 'nullable|integer|between:1,65535|required_with:containers.*.container_port',
            'containers.*.container_port' => 'nullable|integer|between:1,65535|required_with:containers.*.host_port',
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
