<?php

declare(strict_types=1);

namespace App\GraphQL\Mutations\Environment;

use App\Models\Environment;
use App\Models\User;
use App\Modules\Projects\EnvironmentManagement;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Validator;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

final readonly class CreateEnvironment
{
    public function __construct(private EnvironmentManagement $environments) {}

    /**
     * @param array{input: array{
     *     projectId: string, name: string,
     *     serverId?: string|null,
     *     description?: string|null,
     *     image?: string|null,
     *     containerPort?: int|null,
     *     hostPort?: int|null, containers?: list<array{name: string, image?: string|null, containerPort?: int|null, hostPort?: int|null, id?: string|null}>
     * }} $args
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): Environment
    {
        $user = $context->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }
        Validator::make($args['input'], [
            'name' => ['required', 'string', 'max:100'],
            'serverId' => ['nullable', 'string'],
            'description' => ['nullable', 'string', 'max:10000'],
            'image' => ['nullable', 'string', 'max:255'],
            'containerPort' => ['nullable', 'integer', 'between:1,65535'],
            'hostPort' => ['nullable', 'integer', 'between:1,65535'],
            'containers' => ['sometimes', 'array', 'max:100'],
            'containers.*.id' => ['nullable', 'uuid'],
            'containers.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'containers.*.image' => ['nullable', 'string', 'max:255'],
            'containers.*.containerPort' => ['nullable', 'integer', 'between:1,65535'],
            'containers.*.hostPort' => ['nullable', 'integer', 'between:1,65535'],

        ])->validate();

        $input = $args['input'];
        unset($input['projectId']);

        return $this->environments->create($user, $args['input']['projectId'], $input);
    }
}
