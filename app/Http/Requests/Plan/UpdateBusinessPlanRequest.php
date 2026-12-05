<?php

namespace App\Http\Requests\Plan;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:180'],
            'executive_summary' => ['nullable', 'string', 'max:15000'],
            'business_description' => ['nullable', 'string', 'max:15000'],
            'products_services' => ['nullable', 'string', 'max:15000'],
            'target_market' => ['nullable', 'string', 'max:15000'],
            'marketing_plan' => ['nullable', 'string', 'max:15000'],
            'operational_plan' => ['nullable', 'string', 'max:15000'],
            'startup_cost_estimates' => ['nullable', 'array', 'max:50'],
            'startup_cost_estimates.*.item' => ['required_with:startup_cost_estimates', 'string', 'max:180'],
            'startup_cost_estimates.*.amount' => ['required_with:startup_cost_estimates', 'numeric', 'min:0', 'max:999999999'],
            'startup_cost_estimates.*.notes' => ['nullable', 'string', 'max:300'],
            'financial_projections' => ['nullable', 'array'],
            'financial_projections.disclaimer' => ['nullable', 'string', 'max:1000'],
            'financial_projections.assumptions' => ['nullable', 'array', 'max:20'],
            'financial_projections.assumptions.*' => ['string', 'max:300'],
            'financial_projections.monthly_estimates' => ['nullable', 'array', 'max:24'],
            'financial_projections.monthly_estimates.*.period' => ['required_with:financial_projections.monthly_estimates', 'string', 'max:100'],
            'financial_projections.monthly_estimates.*.estimated_revenue' => ['required_with:financial_projections.monthly_estimates', 'numeric', 'min:0'],
            'financial_projections.monthly_estimates.*.estimated_expenses' => ['required_with:financial_projections.monthly_estimates', 'numeric', 'min:0'],
            'financial_projections.monthly_estimates.*.estimated_net' => ['required_with:financial_projections.monthly_estimates', 'numeric'],
            'risk_analysis' => ['nullable', 'string', 'max:15000'],
            'assumptions_notes' => ['nullable', 'string', 'max:5000'],
            'create_version' => ['sometimes', 'boolean'],
            'change_summary' => ['nullable', 'string', 'max:255'],
        ];
    }
}
