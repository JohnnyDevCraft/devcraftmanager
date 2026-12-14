<?php

namespace App\Http\Requests\Api\V1;

use App\Services\Sync\SyncInventory;
use App\Services\Sync\SyncService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncInventoryRequest extends FormRequest
{
    /**
     * The installation.bound middleware has already authorized the caller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'entity_type' => ['required', 'string', Rule::in(array_keys(SyncService::ENTITY_APPLIERS))],
            'cursor' => ['nullable', 'uuid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.SyncInventory::MAX_PER_PAGE],
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? SyncInventory::MAX_PER_PAGE);
    }
}
