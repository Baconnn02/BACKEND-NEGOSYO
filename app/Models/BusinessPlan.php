<?php

namespace App\Models;

use App\Enums\PlanStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class BusinessPlan extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_idea_id',
        'user_id',
        'title',
        'executive_summary',
        'business_description',
        'products_services',
        'target_market',
        'marketing_plan',
        'operational_plan',
        'startup_cost_estimates',
        'financial_projections',
        'risk_analysis',
        'assumptions_notes',
        'status',
        'current_version',
        'model_name',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'startup_cost_estimates' => 'array',
            'financial_projections' => 'array',
            'status' => PlanStatus::class,
            'current_version' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function toSnapshot(): array
    {
        return [
            'title' => $this->title,
            'executive_summary' => $this->executive_summary,
            'business_description' => $this->business_description,
            'products_services' => $this->products_services,
            'target_market' => $this->target_market,
            'marketing_plan' => $this->marketing_plan,
            'operational_plan' => $this->operational_plan,
            'startup_cost_estimates' => $this->startup_cost_estimates,
            'financial_projections' => $this->financial_projections,
            'risk_analysis' => $this->risk_analysis,
            'assumptions_notes' => $this->assumptions_notes,
        ];
    }

    public function businessIdea(): BelongsTo
    {
        return $this->belongsTo(BusinessIdea::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(BusinessPlanVersion::class)->orderByDesc('version_number');
    }

    public function municipalReviews(): HasMany
    {
        return $this->hasMany(MunicipalReview::class)->latest();
    }

    public function latestReview(): HasOne
    {
        return $this->hasOne(MunicipalReview::class)->latestOfMany();
    }

    public function assistanceRequests(): HasMany
    {
        return $this->hasMany(AssistanceRequest::class);
    }
}
