<?php

namespace App\Models;

use App\Enums\DirectiveStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $directive_id
 * @property string|null $source_event_id
 * @property DirectiveStatus|null $previous_status
 * @property DirectiveStatus $new_status
 * @property string|null $message
 * @property array<string, mixed>|null $payload
 * @property Carbon $occurred_at
 * @property Carbon $received_at
 */
class DirectiveEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'previous_status' => DirectiveStatus::class,
            'new_status' => DirectiveStatus::class,
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Directive, $this>
     */
    public function directive(): BelongsTo
    {
        return $this->belongsTo(Directive::class);
    }
}
