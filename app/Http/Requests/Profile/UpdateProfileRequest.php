<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'max:30'],
            'barangay' => ['nullable', 'string', 'max:100'],
            'address_details' => ['nullable', 'string', 'max:255'],
            'skills' => ['nullable', 'array', 'max:20'],
            'skills.*' => ['string', 'max:80'],
            'interests' => ['nullable', 'array', 'max:20'],
            'interests.*' => ['string', 'max:80'],
            'business_experience' => ['nullable', 'string', 'max:2000'],
            'available_capital' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'education_level' => ['nullable', 'string', 'max:100'],
        ];
    }
}
