<?php

declare(strict_types=1);

namespace App\GraphQL\Queries\Environment;

use App\Models\User;
use App\Modules\ConfigurationBuilder\BuildCompose;
use App\Modules\Projects\EnvironmentManagement;
use Illuminate\Auth\AuthenticationException;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

final readonly class ComposePreview
{
    public function __construct(private EnvironmentManagement $environments, private BuildCompose $builder) {}

    /** @param array{environmentId: string} $args */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): ?string
    {
        $user = $context->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        $environment = $this->environments->find($user, $args['environmentId']);
        if ($environment === null) {
            return null;
        }

        $environment->load('serviceConfigurations.service');

        return $this->builder->handle($environment->containerConfigurations());
    }
}
