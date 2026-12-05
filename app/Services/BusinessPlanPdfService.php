<?php

namespace App\Services;

use App\Models\BusinessPlan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class BusinessPlanPdfService
{
    public function __construct(
        private readonly SystemSettingService $settings,
    ) {}

    public function download(BusinessPlan $plan): Response
    {
        $plan->loadMissing(['businessIdea.category', 'user.entrepreneurProfile', 'latestReview.reviewer']);

        $startupTotal = collect($plan->startup_cost_estimates ?? [])
            ->sum(fn ($item) => (float) ($item['amount'] ?? 0));

        $pdf = Pdf::loadView('pdf.business-plan', [
            'plan' => $plan,
            'startupTotal' => $startupTotal,
            'municipalityName' => (string) $this->settings->get('municipality_name', config('negosyo.municipality_name')),
            'advisoryDisclaimer' => (string) $this->settings->get('advisory_disclaimer', config('negosyo.advisory_disclaimer')),
            'municipalDisclaimer' => (string) $this->settings->get('municipal_disclaimer', config('negosyo.municipal_disclaimer')),
            'generatedAt' => now()->format('F d, Y g:i A'),
        ])->setPaper('a4', 'portrait');

        $filename = Str::slug($plan->title ?: 'business-plan').'-v'.$plan->current_version.'.pdf';

        return $pdf->download($filename);
    }
}
