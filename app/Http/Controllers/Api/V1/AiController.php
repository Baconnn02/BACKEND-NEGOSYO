<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\IdeaStatus;
use App\Enums\PlanStatus;
use App\Exceptions\AiServiceException;
use App\Http\Controllers\Controller;
use App\Http\Resources\AiEvaluationResource;
use App\Http\Resources\BusinessPlanResource;
use App\Models\AiEvaluation;
use App\Models\BusinessIdea;
use App\Models\BusinessPlan;
use App\Models\BusinessPlanVersion;
use App\Services\ActivityLogService;
use App\Services\GeminiService;
use App\Services\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AiController extends Controller
{
    public function __construct(
        private readonly GeminiService $gemini,
        private readonly SystemSettingService $settings,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function evaluateIdea(Request $request, BusinessIdea $idea): JsonResponse
    {
        $this->authorize('evaluate', $idea);

        if ($limitResponse = $this->checkDailyLimit($request)) {
            return $limitResponse;
        }

        $disclaimer = (string) $this->settings->get('advisory_disclaimer', config('negosyo.advisory_disclaimer'));

        try {
            $result = $this->gemini->evaluateBusinessIdea($idea);

            $evaluation = DB::transaction(function () use ($idea, $request, $result, $disclaimer) {
                $evaluation = AiEvaluation::create([
                    'business_idea_id' => $idea->id,
                    'requested_by' => $request->user()->id,
                    'overall_summary' => $result['data']['overall_summary'],
                    'strengths' => $result['data']['strengths'],
                    'weaknesses' => $result['data']['weaknesses'],
                    'opportunities' => $result['data']['opportunities'],
                    'risks' => $result['data']['risks'],
                    'target_market_suggestions' => $result['data']['target_market_suggestions'],
                    'missing_information' => $result['data']['missing_information'],
                    'improvement_recommendations' => $result['data']['improvement_recommendations'],
                    'potential_challenges' => $result['data']['potential_challenges'],
                    'advisory_disclaimer' => $disclaimer,
                    'model_name' => $result['model'],
                    'prompt_version' => $result['prompt_version'],
                    'token_usage' => $result['token_usage'],
                    'status' => 'completed',
                ]);

                if (in_array($idea->status, [IdeaStatus::Draft, IdeaStatus::Submitted], true)) {
                    $idea->update(['status' => IdeaStatus::Evaluated]);
                }

                return $evaluation;
            });

            $this->activityLog->log(
                action: 'ai.idea_evaluated',
                description: "Generated AI advisory evaluation for '{$idea->business_name}'.",
                actor: $request->user(),
                subject: $evaluation,
                metadata: ['model' => $result['model'], 'idea_id' => $idea->id],
                request: $request,
            );

            return response()->json([
                'message' => 'AI advisory evaluation completed. Please review carefully and verify local assumptions.',
                'data' => new AiEvaluationResource($evaluation),
            ], 201);
        } catch (AiServiceException $e) {
            AiEvaluation::create([
                'business_idea_id' => $idea->id,
                'requested_by' => $request->user()->id,
                'advisory_disclaimer' => $disclaimer,
                'model_name' => (string) config('gemini.model'),
                'prompt_version' => (string) config('gemini.prompt_version'),
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    public function generatePlan(Request $request, BusinessIdea $idea): JsonResponse
    {
        $this->authorize('evaluate', $idea);

        $validated = $request->validate([
            'additional_context' => ['nullable', 'string', 'max:1200'],
        ]);

        if ($limitResponse = $this->checkDailyLimit($request)) {
            return $limitResponse;
        }

        try {
            $result = $this->gemini->generateBusinessPlan($idea, $validated['additional_context'] ?? null);

            $plan = DB::transaction(function () use ($idea, $request, $result) {
                $plan = BusinessPlan::create([
                    'business_idea_id' => $idea->id,
                    'user_id' => $idea->user_id,
                    'title' => $result['data']['title'],
                    'executive_summary' => $result['data']['executive_summary'],
                    'business_description' => $result['data']['business_description'],
                    'products_services' => $result['data']['products_services'],
                    'target_market' => $result['data']['target_market'],
                    'marketing_plan' => $result['data']['marketing_plan'],
                    'operational_plan' => $result['data']['operational_plan'],
                    'startup_cost_estimates' => $result['data']['startup_cost_estimates'],
                    'financial_projections' => $result['data']['financial_projections'],
                    'risk_analysis' => $result['data']['risk_analysis'],
                    'assumptions_notes' => $result['data']['assumptions_notes'],
                    'status' => PlanStatus::Draft,
                    'current_version' => 1,
                    'model_name' => $result['model'],
                ]);

                BusinessPlanVersion::create([
                    'business_plan_id' => $plan->id,
                    'version_number' => 1,
                    'snapshot' => $plan->toSnapshot(),
                    'change_summary' => 'Initial AI-generated advisory business plan draft',
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                ]);

                $idea->update(['status' => IdeaStatus::PlanGenerated]);

                return $plan;
            });

            $plan->load(['businessIdea.category', 'versions.creator']);

            $this->activityLog->log(
                action: 'ai.plan_generated',
                description: "Generated initial AI business plan draft for '{$idea->business_name}'.",
                actor: $request->user(),
                subject: $plan,
                metadata: ['model' => $result['model'], 'idea_id' => $idea->id],
                request: $request,
            );

            return response()->json([
                'message' => 'Editable initial business plan draft generated. Review and customize all estimates before use.',
                'data' => new BusinessPlanResource($plan),
            ], 201);
        } catch (AiServiceException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->errorCode,
            ], $e->statusCode);
        }
    }

    private function checkDailyLimit(Request $request): ?JsonResponse
    {
        $dailyLimit = max(1, (int) $this->settings->get('ai_daily_limit_per_user', 15));
        $userId = $request->user()->id;

        $todayEvaluations = AiEvaluation::where('requested_by', $userId)
            ->where('status', 'completed')
            ->whereDate('created_at', today())
            ->count();

        $todayPlans = BusinessPlan::where('user_id', $userId)
            ->whereNotNull('model_name')
            ->whereDate('created_at', today())
            ->count();

        if (($todayEvaluations + $todayPlans) >= $dailyLimit) {
            return response()->json([
                'message' => "Daily AI usage limit ({$dailyLimit} requests) reached. Please try again tomorrow.",
                'code' => 'AI_DAILY_LIMIT_REACHED',
            ], 429);
        }

        return null;
    }
}
