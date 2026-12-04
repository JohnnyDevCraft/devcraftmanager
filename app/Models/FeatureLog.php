<?php

namespace App\Models;

use App\Enums\FeatureLogType;
use App\Enums\FeatureStatus;
use App\Models\Concerns\SynchronizedEntity;
use App\Models\Contracts\SynchronizedModel;
use Database\Factories\FeatureLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $installation_id
 * @property string $source_id
 * @property int $source_revision
 * @property Carbon $synced_at
 * @property string $feature_id
 * @property FeatureLogType $type
 * @property FeatureStatus $status
 * @property string|null $content
 * @property Carbon|null $log_date
 * @property string|null $author_name
 * @property string|null $author_type
 */
class FeatureLog extends Model implements SynchronizedModel
{
    /** @use HasFactory<FeatureLogFactory> */
    use HasFactory, SynchronizedEntity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'type' => FeatureLogType::class,
            'status' => FeatureStatus::class,
            'log_date' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Feature, $this>
     */
    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }
}
