<?php

namespace App\Services\Sync\Appliers;

use App\Models\Contracts\SynchronizedModel;
use App\Models\Installation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

abstract class EntityApplier
{
    /**
     * The Eloquent model class this applier maintains.
     *
     * @return class-string<Model&SynchronizedModel>
     */
    abstract public function modelClass(): string;

    /**
     * Validation rules for the record's data payload.
     *
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    /**
     * Map a validated source payload onto Manager column values. Parent
     * references arrive as source ids and are resolved to Manager ids here.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    abstract public function attributes(array $data, Installation $installation): array;

    /**
     * Hook invoked after a record is created or updated.
     */
    public function applied(Model $model, bool $created, ?string $previousStatus): void {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        return Validator::make($data, $this->rules())->validate();
    }

    /**
     * Resolve a required parent entity synchronized from the same installation.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @return TModel
     */
    protected function resolveParent(string $class, Installation $installation, string $sourceId, string $field): Model
    {
        // Include soft-deleted parents so foreign keys stay resolvable while
        // deletions propagate.
        $parent = $class::query()
            ->withoutGlobalScopes()
            ->where('installation_id', $installation->id)
            ->where('source_id', $sourceId)
            ->first();

        if ($parent === null) {
            throw ValidationException::withMessages([
                $field => "Referenced {$class} with source id {$sourceId} has not been synchronized.",
            ]);
        }

        return $parent;
    }

    /**
     * Resolve an optional parent entity, returning null when no reference is given.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @return TModel|null
     */
    protected function resolveOptionalParent(string $class, Installation $installation, ?string $sourceId, string $field): ?Model
    {
        if ($sourceId === null || $sourceId === '') {
            return null;
        }

        return $this->resolveParent($class, $installation, $sourceId, $field);
    }

    /**
     * Remove embedded credentials (user:password@) from a repository URL.
     */
    protected function stripUrlCredentials(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }

        return preg_replace('#^([a-z][a-z0-9+.-]*://)[^/@]+@#i', '$1', $url) ?? $url;
    }
}
