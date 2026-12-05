<?php

namespace App\Http\Requests\Idea;

use App\Enums\IdeaStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBusinessIdeaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'min:3', 'max:160'],
            'category_id' => ['required', 'integer', Rule::exists('business_categories', 'id')->where('is_active', true)],
            'description' => ['required', 'string', 'min:20', 'max:3000'],
            'products_services' => ['required', 'string', 'min:10', 'max:2000'],
            'proposed_location' => ['required', 'string', 'min:3', 'max:180'],
            'estimated_capital' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'target_customers' => ['required', 'string', 'min:10', 'max:1500'],
            'business_goals' => ['required', 'string', 'min:10', 'max:1500'],
            'status' => ['nullable', 'string', Rule::in([IdeaStatus::Draft->value, IdeaStatus::Submitted->value])],
        ];
    }
}
