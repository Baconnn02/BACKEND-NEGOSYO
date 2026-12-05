<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssistanceStatus;
use App\Enums\PlanStatus;
use App\Enums\RegistrationStatus;
use App\Enums\TrainingStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AiEvaluation;
use App\Models\AssistanceRequest;
use App\Models\BusinessCategory;
use App\Models\BusinessIdea;
use App\Models\BusinessPlan;
use App\Models\EntrepreneurProfile;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use App\Services\SystemSettingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardReportController extends Controller
{
    public function __construct(
        private readonly SystemSettingService $settings,
    ) {}

    public function entrepreneurDashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = EntrepreneurProfile::where('user_id', $user->id)->first();

        $profileFields = [
            $profile?->phone,
            $profile?->barangay,
            $profile?->business_experience,
            $profile?->available_capital !== null ? 'yes' : null,
            ! empty($profile?->skills) ? 'yes' : null,
            ! empty($profile?->interests) ? 'yes' : null,
        ];
        $filledFields = count(array_filter($profileFields, fn ($v) => $v !== null && $v !== ''));
        $profileCompletion = (int) round(($filledFields / count($profileFields)) * 100);

        $ideasCount = BusinessIdea::where('user_id', $user->id)->count();
        $evaluationsCount = AiEvaluation::where('requested_by', $user->id)->where('status', 'completed')->count();
        $plansCount = BusinessPlan::where('user_id', $user->id)->count();
        $submittedPlansCount = BusinessPlan::where('user_id', $user->id)
            ->where('status', '!=', PlanStatus::Draft->value)
            ->count();
        $openAssistanceCount = AssistanceRequest::where('user_id', $user->id)
            ->whereIn('status', [AssistanceStatus::Pending->value, AssistanceStatus::InProgress->value])
            ->count();
        $registeredTrainingsCount = TrainingRegistration::where('user_id', $user->id)
            ->whereIn('status', [RegistrationStatus::Registered->value, RegistrationStatus::Attended->value])
            ->count();

        $recentIdeas = BusinessIdea::where('user_id', $user->id)
            ->with('category')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn ($idea) => [
                'id' => $idea->id,
                'business_name' => $idea->business_name,
                'category' => $idea->category?->name,
                'status' => $idea->status?->value ?? (string) $idea->status,
                'estimated_capital' => (float) $idea->estimated_capital,
                'updated_at' => $idea->updated_at?->toIso8601String(),
            ]);

        $recentPlans = BusinessPlan::where('user_id', $user->id)
            ->latest('updated_at')
            ->limit(5)
            ->get()
            ->map(fn ($plan) => [
                'id' => $plan->id,
                'title' => $plan->title,
                'status' => $plan->status?->value ?? (string) $plan->status,
                'current_version' => (int) $plan->current_version,
                'updated_at' => $plan->updated_at?->toIso8601String(),
            ]);

        $upcomingTrainings = TrainingProgram::where('status', TrainingStatus::Published->value)
            ->where('schedule_start', '>=', now())
            ->orderBy('schedule_start')
            ->limit(3)
            ->get(['id', 'title', 'location', 'schedule_start', 'capacity']);

        return response()->json([
            'counts' => [
                'ideas' => $ideasCount,
                'evaluations' => $evaluationsCount,
                'plans' => $plansCount,
                'submitted_plans' => $submittedPlansCount,
                'open_assistance' => $openAssistanceCount,
                'registered_trainings' => $registeredTrainingsCount,
                'profile_completion' => $profileCompletion,
            ],
            'recent_ideas' => $recentIdeas,
            'recent_plans' => $recentPlans,
            'upcoming_trainings' => $upcomingTrainings,
        ]);
    }

    public function municipalDashboard(): JsonResponse
    {
        $plansByStatus = BusinessPlan::query()
            ->where('status', '!=', PlanStatus::Draft->value)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $ideasByCategory = BusinessCategory::query()
            ->leftJoin('business_ideas', function ($join) {
                $join->on('business_categories.id', '=', 'business_ideas.category_id')
                    ->whereNull('business_ideas.deleted_at');
            })
            ->select('business_categories.name', DB::raw('COUNT(business_ideas.id) as total'))
            ->groupBy('business_categories.id', 'business_categories.name')
            ->orderByDesc('total')
            ->get();

        $entrepreneursByBarangay = EntrepreneurProfile::query()
            ->whereNotNull('barangay')
            ->where('barangay', '!=', '')
            ->select('barangay', DB::raw('COUNT(*) as total'))
            ->groupBy('barangay')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $monthlyTrend = $this->buildMonthlyTrend(6);

        $recentSubmissions = BusinessPlan::query()
            ->where('status', '!=', PlanStatus::Draft->value)
            ->with(['user.entrepreneurProfile', 'businessIdea.category'])
            ->latest('submitted_at')
            ->limit(6)
            ->get()
            ->map(fn ($plan) => [
                'id' => $plan->id,
                'title' => $plan->title,
                'status' => $plan->status?->value ?? (string) $plan->status,
                'entrepreneur' => $plan->user?->name,
                'barangay' => $plan->user?->entrepreneurProfile?->barangay,
                'category' => $plan->businessIdea?->category?->name,
                'submitted_at' => $plan->submitted_at?->toIso8601String(),
            ]);

        return response()->json([
            'counts' => [
                'submitted_for_guidance' => (int) ($plansByStatus[PlanStatus::SubmittedForGuidance->value] ?? 0),
                'under_review' => (int) ($plansByStatus[PlanStatus::UnderReview->value] ?? 0),
                'revision_requested' => (int) ($plansByStatus[PlanStatus::RevisionRequested->value] ?? 0),
                'guidance_provided' => (int) ($plansByStatus[PlanStatus::GuidanceProvided->value] ?? 0),
                'closed_plans' => (int) ($plansByStatus[PlanStatus::Closed->value] ?? 0),
                'open_assistance_requests' => AssistanceRequest::whereIn('status', [
                    AssistanceStatus::Pending->value,
                    AssistanceStatus::InProgress->value,
                ])->count(),
                'published_trainings' => TrainingProgram::where('status', TrainingStatus::Published->value)->count(),
                'total_entrepreneurs' => User::where('role', UserRole::Entrepreneur->value)->where('is_active', true)->count(),
            ],
            'ideas_by_category' => $ideasByCategory,
            'entrepreneurs_by_barangay' => $entrepreneursByBarangay,
            'monthly_trend' => $monthlyTrend,
            'recent_submissions' => $recentSubmissions,
        ]);
    }

    public function adminDashboard(): JsonResponse
    {
        $usersByRole = User::select('role', DB::raw('COUNT(*) as total'))
            ->groupBy('role')
            ->pluck('total', 'role');

        $recentLogs = ActivityLog::with('user:id,name,email,role')
            ->latest('created_at')
            ->limit(10)
            ->get();

        return response()->json([
            'counts' => [
                'total_users' => User::count(),
                'active_users' => User::where('is_active', true)->count(),
                'entrepreneurs' => (int) ($usersByRole[UserRole::Entrepreneur->value] ?? 0),
                'municipal_personnel' => (int) ($usersByRole[UserRole::MunicipalPersonnel->value] ?? 0),
                'admins' => (int) ($usersByRole[UserRole::Admin->value] ?? 0),
                'business_ideas' => BusinessIdea::count(),
                'ai_evaluations' => AiEvaluation::where('status', 'completed')->count(),
                'business_plans' => BusinessPlan::count(),
                'active_categories' => BusinessCategory::where('is_active', true)->count(),
                'training_programs' => TrainingProgram::count(),
            ],
            'monthly_trend' => $this->buildMonthlyTrend(6),
            'recent_activity' => $recentLogs,
        ]);
    }

    public function reportSummary(Request $request): JsonResponse
    {
        $data = $this->compileReportData($request);

        return response()->json($data);
    }

    public function exportReport(Request $request): StreamedResponse|Response
    {
        $request->validate([
            'format' => ['nullable', 'string', 'in:csv,pdf'],
        ]);

        $format = strtolower((string) $request->query('format', 'csv'));
        $data = $this->compileReportData($request);

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('pdf.summary-report', [
                'report' => $data,
                'municipalityName' => (string) $this->settings->get('municipality_name', config('negosyo.municipality_name')),
                'generatedAt' => now()->format('F d, Y g:i A'),
            ])->setPaper('a4', 'landscape');

            return $pdf->download('negosyoconnect-report-'.now()->format('Ymd-His').'.pdf');
        }

        $filename = 'negosyoconnect-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Plan ID',
                'Business Plan Title',
                'Business Idea',
                'Category',
                'Entrepreneur',
                'Barangay',
                'Estimated Capital (PHP)',
                'Status',
                'Version',
                'Submitted At',
            ]);

            foreach ($data['plans'] as $row) {
                fputcsv($handle, [
                    $row['id'],
                    $row['title'],
                    $row['business_name'],
                    $row['category'],
                    $row['entrepreneur'],
                    $row['barangay'],
                    number_format((float) $row['estimated_capital'], 2, '.', ''),
                    $row['status'],
                    $row['current_version'],
                    $row['submitted_at'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function compileReportData(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'category_id' => ['nullable', 'integer', 'exists:business_categories,id'],
            'barangay' => ['nullable', 'string', 'max:100'],
        ]);

        $from = ! empty($validated['from']) ? Carbon::parse((string) $validated['from'])->startOfDay() : null;
        $to = ! empty($validated['to']) ? Carbon::parse((string) $validated['to'])->endOfDay() : null;
        $categoryId = ! empty($validated['category_id']) ? (int) $validated['category_id'] : null;
        $barangay = trim((string) ($validated['barangay'] ?? ''));

        $ideasQuery = BusinessIdea::query()->with(['category', 'user.entrepreneurProfile']);
        $plansQuery = BusinessPlan::query()->with(['businessIdea.category', 'user.entrepreneurProfile']);

        if ($from) {
            $ideasQuery->where('created_at', '>=', $from);
            $plansQuery->where('created_at', '>=', $from);
        }
        if ($to) {
            $ideasQuery->where('created_at', '<=', $to);
            $plansQuery->where('created_at', '<=', $to);
        }
        if ($categoryId) {
            $ideasQuery->where('category_id', $categoryId);
            $plansQuery->whereHas('businessIdea', fn ($q) => $q->where('category_id', $categoryId));
        }
        if ($barangay !== '') {
            $ideasQuery->whereHas('user.entrepreneurProfile', fn ($q) => $q->where('barangay', $barangay));
            $plansQuery->whereHas('user.entrepreneurProfile', fn ($q) => $q->where('barangay', $barangay));
        }

        $plans = $plansQuery->latest('updated_at')->limit(200)->get();

        return [
            'filters' => [
                'from' => $from?->toDateString(),
                'to' => $to?->toDateString(),
                'category_id' => $categoryId,
                'barangay' => $barangay ?: null,
            ],
            'summary' => [
                'total_ideas' => $ideasQuery->count(),
                'total_plans' => $plans->count(),
                'submitted_plans' => $plans->filter(fn ($p) => $p->status !== PlanStatus::Draft)->count(),
                'guidance_provided' => $plans->filter(fn ($p) => $p->status === PlanStatus::GuidanceProvided)->count(),
                'revision_requested' => $plans->filter(fn ($p) => $p->status === PlanStatus::RevisionRequested)->count(),
                'total_training_registrations' => TrainingRegistration::whereIn('status', [
                    RegistrationStatus::Registered->value,
                    RegistrationStatus::Attended->value,
                ])->count(),
                'attended_participants' => TrainingRegistration::where('status', RegistrationStatus::Attended->value)->count(),
            ],
            'plans' => $plans->map(fn ($plan) => [
                'id' => $plan->id,
                'title' => $plan->title,
                'business_name' => $plan->businessIdea?->business_name ?? 'N/A',
                'category' => $plan->businessIdea?->category?->name ?? 'N/A',
                'entrepreneur' => $plan->user?->name ?? 'N/A',
                'barangay' => $plan->user?->entrepreneurProfile?->barangay ?? 'Unspecified',
                'estimated_capital' => (float) ($plan->businessIdea?->estimated_capital ?? 0),
                'status' => $plan->status?->value ?? (string) $plan->status,
                'current_version' => (int) $plan->current_version,
                'submitted_at' => $plan->submitted_at?->toDateTimeString(),
            ])->values()->all(),
        ];
    }

    private function buildMonthlyTrend(int $months): array
    {
        $trend = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now()->subMonths($i)->startOfMonth();
            $end = now()->subMonths($i)->endOfMonth();

            $trend[] = [
                'month' => $start->format('M Y'),
                'ideas' => BusinessIdea::whereBetween('created_at', [$start, $end])->count(),
                'plans' => BusinessPlan::whereBetween('created_at', [$start, $end])->count(),
                'evaluations' => AiEvaluation::where('status', 'completed')->whereBetween('created_at', [$start, $end])->count(),
            ];
        }

        return $trend;
    }
}
