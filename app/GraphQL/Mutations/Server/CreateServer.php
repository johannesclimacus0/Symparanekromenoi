<?php

declare(strict_types=1);

namespace App\GraphQL\Mutations\Server;

use App\Models\Server;
use App\Models\User;
use App\Modules\Servers\ServerInventory;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Validator;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

final readonly class CreateServer
{
    public function __construct(private ServerInventory $inventory) {}

    /** @param array{input: array{workspaceId: string, name: string, address: string, description?: string|null, sshPort?: int|null, sshUser?: string|null, sshHostKeyFingerprint?: string|null}} $args */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): Server
    {
        $user = $context->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }
        Validator::make($args['input'], [
            'name' => 'required|string|max:255',
            'address' => 'required|string|max:255',
            'description' => 'nullable|string|max:10000',
            'sshPort' => 'sometimes|required|integer|between:1,65535',
            'sshUser' => 'nullable|string|max:255',
            'sshHostKeyFingerprint' => 'nullable|string|regex:/^SHA256:[A-Za-z0-9+\/]{43}$/',
        ])->validate();
        $input = $args['input'];
        unset($input['workspaceId']);
        foreach (['sshPort' => 'ssh_port', 'sshUser' => 'ssh_user', 'sshHostKeyFingerprint' => 'ssh_host_key_fingerprint'] as $field => $column) {
            if (array_key_exists($field, $input)) {
                $input[$column] = $input[$field];
                unset($input[$field]);
            }
        }

        return $this->inventory->create($user, $args['input']['workspaceId'], $input);
    }
}
