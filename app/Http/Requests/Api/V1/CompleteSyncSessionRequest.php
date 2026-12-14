<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\SyncSessionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteSyncSessionRequest extends FormRequest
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
            'status' => ['nullable', Rule::enum(SyncSessionStatus::class)],
            'error_message' => ['nullable', 'string'],
            'coverage_complete' => ['sometimes', 'boolean'],
        ];
    }

    public function reportedStatus(): ?SyncSessionStatus
    {
        $status = $this->validated('status');

        return $status === null ? null : SyncSessionStatus::from($status);
    }

    /**
     * Absent means false: a client that does not declare coverage never
     * causes an inferred deletion.
     */
    public function declaresCoverageComplete(): bool
    {
        return $this->boolean('coverage_complete');
    }
}
