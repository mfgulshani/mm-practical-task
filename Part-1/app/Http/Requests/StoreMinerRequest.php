<?php

namespace App\Http\Requests;

use App\Rules\StratumUrl;
use Illuminate\Foundation\Http\FormRequest;

class StoreMinerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'ip_address' => ['required', 'ip'],
            'pool_url' => ['required', 'string', 'max:255', new StratumUrl],
            // Pool worker names end up in the stratum "mining.authorize" call: keep them boring.
            'worker_name' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'ip_address' => is_string($this->ip_address) ? trim($this->ip_address) : $this->ip_address,
            'pool_url' => is_string($this->pool_url) ? trim($this->pool_url) : $this->pool_url,
            'worker_name' => is_string($this->worker_name) ? trim($this->worker_name) : $this->worker_name,
        ]);
    }
}
