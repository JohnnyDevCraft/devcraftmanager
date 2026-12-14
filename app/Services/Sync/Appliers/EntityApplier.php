<?php

namespace App\Services\Sync\Appliers;

use App\Exceptions\SyncRecordRejectedException;
use App\Models\Contracts\SynchronizedModel;
use App\Models\Installation;
use App\Services\Sync\SyncService;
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
     * When no row has the incoming source id, return an existing row (trashed
     * or live) that the record should take over instead of inserting a new
     * one. The sync service adopts it only when the record is newer.
     *
     * @param  array<string, mixed>  $attributes  validated and resolved column values
     * @return (Model&SynchronizedModel)|null
     */
    public function findReusableRow(array $attributes, Installation $installation): ?Model
    {
        return null;
    }

    /**
     * Refuse an update that would break a constraint the payload cannot see.
     *
     * @param  array<string, mixed>  $attributes  validated and resolved column values
     *
     * @throws ValidationException
     */
    public function guardUpdate(Model $existing, array $attributes): void {}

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
            throw SyncRecordRejectedException::missingParent($field, $this->entityTypeOf($class), $sourceId);
        }

        return $parent;
    }

    /**
     * The wire entity type of a synchronized model class, so messages never
     * expose PHP class names.
     *
     * @param  class-string<Model>  $class
     */
    protected function entityTypeOf(string $class): string
    {
        foreach (SyncService::ENTITY_APPLIERS as $entityType => $applierClass) {
            if (app($applierClass)->modelClass() === $class) {
                return $entityType;
            }
        }

        return 'parent';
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
