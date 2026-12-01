<?php

declare(strict_types=1);

namespace App\GraphQL\Mutations\Deployments;

use App\Models\Deployment;
use App\Models\User;
use App\Modules\Deployments\Actions\RequestComposeTransfer as Action;
use Illuminate\Auth\AuthenticationException;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

final readonly class RequestComposeTransfer
{
    public function __construct(private Action $action) {}

    /** @param array{id: string} $args */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): Deployment
    {
        $user = $context->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $this->action->handle($user, $args['id']);
    }
}
