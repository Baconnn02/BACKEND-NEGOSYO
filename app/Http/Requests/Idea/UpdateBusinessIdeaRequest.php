<?php

namespace App\Http\Requests\Idea;

use App\Enums\IdeaStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBusinessIdeaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_name' => ['sometimes', 'required', 'string', 'min:3', 'max:160'],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:business_categories,id'],
            'description' => ['sometimes', 'required', 'string', 'min:20', 'max:3000'],
            'products_services' => ['sometimes', 'required', 'string', 'min:10', 'max:2000'],
            'proposed_location' => ['sometimes', 'required', 'string', 'min:3', 'max:180'],
            'estimated_capital' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999'],
            'target_customers' => ['sometimes', 'required', 'string', 'min:10', 'max:1500'],
            'business_goals' => ['sometimes', 'required', 'string', 'min:10', 'max:1500'],
            'status' => ['sometimes', 'string', Rule::in([
                IdeaStatus::Draft->value,
                IdeaStatus::Submitted->value,
                IdeaStatus::Archived->value,
            ])],
        ];
    }
}
