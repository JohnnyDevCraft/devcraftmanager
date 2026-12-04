<?php

namespace App\Models;

use App\Enums\ActorType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $user_id
 * @property string|null $installation_id
 * @property string|null $directive_id
 * @property ActorType $actor_type
 * @property string $action
 * @property string|null $entity_type
 * @property string|null $entity_id
 * @property string|null $request_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon $occurred_at
 */
class AuditLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Installation, $this>
     */
    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }

    /**
     * @return BelongsTo<Directive, $this>
     */
    public function directive(): BelongsTo
    {
        return $this->belongsTo(Directive::class);
    }
}
