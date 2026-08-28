<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDealRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // The policy handles authorization in the controller.
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'customer_id' => [
                'required',
                Rule::exists('customers', 'id')->where('user_id', $this->user()->id),
            ],
            'value' => ['required', 'numeric', 'min:0'],
            'stage' => ['required', 'in:prospecting,qualification,proposal,negotiation,won,lost'],
            'expected_close_date' => ['nullable', 'date'],
        ];
    }
}
