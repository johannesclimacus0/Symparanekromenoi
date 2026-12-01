<?php

declare(strict_types=1);

namespace App\Modules\ConfigurationBuilder;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class BuildCompose
{
    /** @param list<array{id: string, name: string, image: string|null, container_port: int|null, host_port: int|null}> $containers */
    public function handle(array $containers): string
    {
        Validator::make(['containers' => $containers], [
            'containers' => 'required|array|min:1',
            'containers.*.name' => 'required|string|distinct|regex:/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/',
            'containers.*.image' => 'required|string|max:255|regex:/^[a-zA-Z0-9][a-zA-Z0-9._:\/@-]*$/',
            'containers.*.container_port' => 'nullable|required_with:containers.*.host_port|integer|between:1,65535',
            'containers.*.host_port' => 'nullable|required_with:containers.*.container_port|integer|between:1,65535',
        ])->validate();

        $ports = [];
        $lines = ['services:'];

        foreach ($containers as $container) {
            $lines[] = '  '.json_encode($container['name'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).':';
            $lines[] = '    image: '.json_encode($container['image'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

            if ($container['host_port'] !== null && $container['container_port'] !== null) {
                if (in_array($container['host_port'], $ports, true)) {
                    throw ValidationException::withMessages(['containers' => 'Each published host port must be unique.']);
                }

                $ports[] = $container['host_port'];
                $lines[] = '    ports:';
                $lines[] = '      - "'.$container['host_port'].':'.$container['container_port'].'"';
            }
        }

        return implode("\n", $lines)."\n";
    }
}
