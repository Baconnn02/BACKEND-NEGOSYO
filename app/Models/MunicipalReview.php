<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MunicipalReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_plan_id',
        'reviewer_id',
        'status',
        'comments',
        'recommendations',
        'disclaimer_acknowledged',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReviewStatus::class,
            'disclaimer_acknowledged' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function businessPlan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
