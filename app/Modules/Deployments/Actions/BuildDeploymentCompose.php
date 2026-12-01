<?php

declare(strict_types=1);

namespace App\Modules\Deployments\Actions;

use App\Models\Deployment;
use App\Modules\ConfigurationBuilder\BuildCompose;
use Illuminate\Validation\ValidationException;

final readonly class BuildDeploymentCompose
{
    public function __construct(private BuildCompose $builder) {}

    public function handle(Deployment $deployment): string
    {
        $snapshot = $deployment->snapshot;
        $legacy = ! array_key_exists('containers', $snapshot);
        $containers = $legacy ? [$snapshot['container'] ?? null] : $snapshot['containers'];

        if (! is_array($containers) || ! array_is_list($containers)) {
            throw ValidationException::withMessages(['containers' => 'The saved container configuration is invalid.']);
        }

        $normalized = [];
        foreach ($containers as $container) {
            if (! is_array($container)) {
                throw ValidationException::withMessages(['containers' => 'The saved container configuration is invalid.']);
            }

            $name = $legacy ? 'app' : ($container['name'] ?? null);
            $image = $container['image'] ?? null;
            $containerPort = $container['container_port'] ?? null;
            $hostPort = $container['host_port'] ?? null;

            if (! is_string($name) || (! is_string($image) && $image !== null)
                || (! is_int($containerPort) && $containerPort !== null)
                || (! is_int($hostPort) && $hostPort !== null)) {
                throw ValidationException::withMessages(['containers' => 'The saved container configuration is invalid.']);
            }

            $normalized[] = [
                'name' => $name,
                'image' => $image,
                'container_port' => $containerPort,
                'host_port' => $hostPort,
            ];
        }

        return $this->builder->handle($normalized);
    }
}
