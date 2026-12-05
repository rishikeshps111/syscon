<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSalaryComponentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->baseRules();
    }

    protected function baseRules(): array
    {
        return [
            'component_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('salary_components', 'component_name')
                    ->where('type', $this->input('type'))
                    ->ignore($this->route('salary_component')),
            ],
            'type' => ['required', Rule::in(['earning', 'deduction'])],
        ];
    }
}
