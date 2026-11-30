<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasUuidRouteKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['server_id', 'private_key'])]
class ServerCredential extends Model
{
    use HasUuidRouteKey;

    protected $hidden = ['private_key'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['private_key' => 'encrypted'];
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
