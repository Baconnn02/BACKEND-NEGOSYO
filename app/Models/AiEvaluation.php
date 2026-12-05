<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiEvaluation extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_idea_id',
        'requested_by',
        'overall_summary',
        'strengths',
        'weaknesses',
        'opportunities',
        'risks',
        'target_market_suggestions',
        'missing_information',
        'improvement_recommendations',
        'potential_challenges',
        'advisory_disclaimer',
        'model_name',
        'prompt_version',
        'token_usage',
        'status',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'strengths' => 'array',
            'weaknesses' => 'array',
            'opportunities' => 'array',
            'risks' => 'array',
            'target_market_suggestions' => 'array',
            'missing_information' => 'array',
            'improvement_recommendations' => 'array',
            'potential_challenges' => 'array',
            'token_usage' => 'array',
        ];
    }

    public function businessIdea(): BelongsTo
    {
        return $this->belongsTo(BusinessIdea::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
