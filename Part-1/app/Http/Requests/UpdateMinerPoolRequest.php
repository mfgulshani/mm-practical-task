<?php

namespace App\Http\Requests;

use App\Rules\StratumUrl;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMinerPoolRequest extends FormRequest
{
    /**
     * Authorization runs BEFORE validation, so a non-owner gets a 403 and learns
     * nothing about the miner (not even whether their payload would have been valid).
     */
    public function authorize(): bool
    {
        return $this->user()?->can('updatePool', $this->route('miner')) ?? false;
    }

    /**
     * Only pool_url is accepted; name/ip/worker/user_id in the payload are ignored.
     */
    public function rules(): array
    {
        return [
            'pool_url' => ['required', 'string', 'max:255', new StratumUrl],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->pool_url)) {
            $this->merge(['pool_url' => trim($this->pool_url)]);
        }
    }
}
