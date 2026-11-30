<?php

declare(strict_types=1);

namespace App\GraphQL\Queries\Environment;

use App\Models\Environment;
use App\Models\Server;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Gate;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

final readonly class EnvironmentServer
{
    /** @param array<string, mixed> $args */
    public function __invoke(Environment $environment, array $args, GraphQLContext $context): ?Server
    {
        $user = $context->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }
        $server = $environment->server;
        if (! $server || Gate::forUser($user)->denies('viewServer', [$environment, $server])) {
            return null;
        }

        return $server;
    }
}
