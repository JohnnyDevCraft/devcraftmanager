<?php

namespace App\Models;

use App\Enums\FeatureDocType;
use App\Models\Concerns\SynchronizedEntity;
use App\Models\Contracts\SynchronizedModel;
use Database\Factories\FeatureDocFactory;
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
 * @property FeatureDocType $type
 * @property string|null $file_name
 * @property string $contents
 * @property string $content_hash
 * @property int $content_size_bytes
 */
class FeatureDoc extends Model implements SynchronizedModel
{
    /** @use HasFactory<FeatureDocFactory> */
    use HasFactory, SynchronizedEntity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'type' => FeatureDocType::class,
            'content_size_bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Feature, $this>
     */
    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    public static function hashContents(string $contents): string
    {
        return hash('sha256', $contents);
    }
}
