<?php

namespace App\Models;

use App\Enums\IdeaStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class BusinessIdea extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'category_id',
        'business_name',
        'description',
        'products_services',
        'proposed_location',
        'estimated_capital',
        'target_customers',
        'business_goals',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'estimated_capital' => 'decimal:2',
            'status' => IdeaStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BusinessCategory::class, 'category_id');
    }

    public function aiEvaluations(): HasMany
    {
        return $this->hasMany(AiEvaluation::class)->latest();
    }

    public function latestEvaluation(): HasOne
    {
        return $this->hasOne(AiEvaluation::class)->latestOfMany();
    }

    public function businessPlans(): HasMany
    {
        return $this->hasMany(BusinessPlan::class)->latest();
    }
}
