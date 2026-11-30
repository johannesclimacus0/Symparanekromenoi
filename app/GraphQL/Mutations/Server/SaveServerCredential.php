<?php

declare(strict_types=1);

namespace App\GraphQL\Mutations\Server;

use App\Models\ServerCredential;
use App\Models\User;
use App\Modules\Servers\ServerInventory;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Validator;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

final readonly class SaveServerCredential
{
    public function __construct(private ServerInventory $inventory) {}

    /** @param array{input: array{serverId: string, privateKey: string}} $args */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): ServerCredential
    {
        $user = $context->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }
        Validator::make($args['input'], [
            'serverId' => 'required|uuid',
            'privateKey' => 'required|string|max:16384',
        ])->validate();

        return $this->inventory->saveCredential($user, $args['input']['serverId'], $args['input']['privateKey']);
    }
}
