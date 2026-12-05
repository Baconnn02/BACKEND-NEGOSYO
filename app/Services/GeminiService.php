<?php

namespace App\Services;

use App\Exceptions\AiServiceException;
use App\Models\AiReferenceDocument;
use App\Models\BusinessIdea;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiService
{
    public function __construct(
        private readonly SystemSettingService $settings,
    ) {}

    /**
     * Evaluate a business idea using Google Gemini with structured JSON output.
     * Deliberately excludes personal identifiers (name, email, phone, home address).
     *
     * @return array{data: array, model: string, prompt_version: string, token_usage: array}
     */
    public function evaluateBusinessIdea(BusinessIdea $idea): array
    {
        $idea->loadMissing('category');

        $payload = $this->sanitizedIdeaPayload($idea);
        $references = $this->approvedReferenceContext($idea->category?->slug);

        $systemInstruction = implode("\n", [
            'You are an advisory small-business planning assistant for micro and small entrepreneurs in the Municipality of Tagoloan, Philippines.',
            'STRICT SAFETY AND HONESTY RULES:',
            '1. Provide balanced, practical, advisory guidance only. NEVER guarantee profit, business success, loan approval, or legal compliance.',
            '2. NEVER fabricate local Tagoloan market statistics, competitor counts, exact government permit fees, tax rates, or exact supplier prices.',
            '3. Clearly note when numbers or market assumptions need local verification, and list specific missing information the entrepreneur should verify.',
            '4. Do not claim official municipal endorsement or regulatory approval.',
            '5. Respond strictly in valid JSON matching the requested schema.',
        ]);

        $userPrompt = "Evaluate the following small business idea and return a structured JSON assessment.\n\n"
            ."BUSINESS IDEA (non-PII):\n".json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            .($references !== '' ? "\n\nAPPROVED GENERAL REFERENCE NOTES:\n{$references}" : '')
            ."\n\nReturn ONLY a JSON object with keys: overall_summary (string), strengths (array of strings), weaknesses (array of strings), opportunities (array of strings), risks (array of strings), target_market_suggestions (array of strings), missing_information (array of strings), improvement_recommendations (array of strings), potential_challenges (array of strings).";

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'overall_summary' => ['type' => 'STRING'],
                'strengths' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'weaknesses' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'opportunities' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'risks' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'target_market_suggestions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'missing_information' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'improvement_recommendations' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'potential_challenges' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ],
            'required' => [
                'overall_summary',
                'strengths',
                'weaknesses',
                'opportunities',
                'risks',
                'target_market_suggestions',
                'missing_information',
                'improvement_recommendations',
                'potential_challenges',
            ],
        ];

        $result = $this->callGemini($systemInstruction, $userPrompt, $schema);
        $validated = $this->validateEvaluationSchema($result['parsed']);

        return [
            'data' => $validated,
            'model' => $result['model'],
            'prompt_version' => (string) config('gemini.prompt_version', 'v1.0'),
            'token_usage' => $result['token_usage'],
        ];
    }

    /**
     * Generate an editable initial business plan draft from a business idea.
     *
     * @return array{data: array, model: string, prompt_version: string, token_usage: array}
     */
    public function generateBusinessPlan(BusinessIdea $idea, ?string $additionalContext = null): array
    {
        $idea->loadMissing(['category', 'latestEvaluation']);

        $payload = $this->sanitizedIdeaPayload($idea);
        if ($idea->latestEvaluation && $idea->latestEvaluation->status === 'completed') {
            $payload['prior_evaluation_highlights'] = [
                'strengths' => array_slice($idea->latestEvaluation->strengths ?? [], 0, 4),
                'risks' => array_slice($idea->latestEvaluation->risks ?? [], 0, 4),
                'missing_information' => array_slice($idea->latestEvaluation->missing_information ?? [], 0, 4),
            ];
        }
        if ($additionalContext) {
            $payload['entrepreneur_additional_notes'] = mb_substr(trim($additionalContext), 0, 1200);
        }

        $references = $this->approvedReferenceContext($idea->category?->slug);

        $systemInstruction = implode("\n", [
            'You are an advisory business plan drafting assistant for aspiring and micro/small entrepreneurs in the Municipality of Tagoloan, Philippines.',
            'STRICT HONESTY AND SAFETY RULES:',
            '1. Generate a clear, practical, editable INITIAL DRAFT business plan.',
            '2. NEVER invent local Tagoloan market statistics, competitor numbers, official municipal permit fees, or guaranteed financial returns.',
            '3. Every startup cost item and financial projection MUST be explicitly labeled as an illustrative estimate based on the entrepreneur\'s stated capital and require local verification.',
            '4. NEVER guarantee profit, business success, loan approval, or legal compliance.',
            '5. Respond strictly in valid JSON matching the requested schema.',
        ]);

        $userPrompt = "Draft an editable initial business plan for the following business idea.\n\n"
            ."BUSINESS IDEA (non-PII):\n".json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            .($references !== '' ? "\n\nAPPROVED GENERAL REFERENCE NOTES:\n{$references}" : '')
            ."\n\nReturn ONLY valid JSON with: title, executive_summary, business_description, products_services, target_market, marketing_plan, operational_plan, startup_cost_estimates (array of {item, amount, notes}), financial_projections ({disclaimer, assumptions: string[], monthly_estimates: array of {period, estimated_revenue, estimated_expenses, estimated_net}}), risk_analysis, and assumptions_notes.";

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'title' => ['type' => 'STRING'],
                'executive_summary' => ['type' => 'STRING'],
                'business_description' => ['type' => 'STRING'],
                'products_services' => ['type' => 'STRING'],
                'target_market' => ['type' => 'STRING'],
                'marketing_plan' => ['type' => 'STRING'],
                'operational_plan' => ['type' => 'STRING'],
                'startup_cost_estimates' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'item' => ['type' => 'STRING'],
                            'amount' => ['type' => 'NUMBER'],
                            'notes' => ['type' => 'STRING'],
                        ],
                        'required' => ['item', 'amount', 'notes'],
                    ],
                ],
                'financial_projections' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'disclaimer' => ['type' => 'STRING'],
                        'assumptions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                        'monthly_estimates' => [
                            'type' => 'ARRAY',
                            'items' => [
                                'type' => 'OBJECT',
                                'properties' => [
                                    'period' => ['type' => 'STRING'],
                                    'estimated_revenue' => ['type' => 'NUMBER'],
                                    'estimated_expenses' => ['type' => 'NUMBER'],
                                    'estimated_net' => ['type' => 'NUMBER'],
                                ],
                                'required' => ['period', 'estimated_revenue', 'estimated_expenses', 'estimated_net'],
                            ],
                        ],
                    ],
                    'required' => ['disclaimer', 'assumptions', 'monthly_estimates'],
                ],
                'risk_analysis' => ['type' => 'STRING'],
                'assumptions_notes' => ['type' => 'STRING'],
            ],
            'required' => [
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
            ],
        ];

        $result = $this->callGemini($systemInstruction, $userPrompt, $schema);
        $validated = $this->validatePlanSchema($result['parsed'], $idea->business_name);

        return [
            'data' => $validated,
            'model' => $result['model'],
            'prompt_version' => (string) config('gemini.prompt_version', 'v1.0'),
            'token_usage' => $result['token_usage'],
        ];
    }

    /**
     * Execute HTTP call against Google Gemini REST API with safe retries & strict JSON parsing.
     *
     * @return array{parsed: array, model: string, token_usage: array}
     */
    private function callGemini(string $systemInstruction, string $userPrompt, array $responseSchema): array
    {
        $apiKey = (string) config('gemini.api_key');
        if (trim($apiKey) === '') {
            throw new AiServiceException(
                'AI service is not configured yet. Please configure GEMINI_API_KEY in the backend environment.',
                503,
                'AI_NOT_CONFIGURED',
            );
        }

        $model = (string) config('gemini.model', 'gemini-2.5-flash');
        $baseUrl = (string) config('gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $timeout = max(10, (int) config('gemini.timeout', 45));
        $maxRetries = max(0, min(3, (int) config('gemini.max_retries', 2)));

        $endpoint = "{$baseUrl}/models/{$model}:generateContent";

        $body = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $userPrompt]],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.4,
                'responseMimeType' => 'application/json',
                'responseSchema' => $responseSchema,
            ],
        ];

        $attempt = 0;
        $lastException = null;

        while ($attempt <= $maxRetries) {
            $attempt++;
            try {
                $response = Http::timeout($timeout)
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                        'x-goog-api-key' => $apiKey,
                    ])
                    ->post($endpoint, $body);

                if ($response->successful()) {
                    $json = $response->json();
                    $rawText = data_get($json, 'candidates.0.content.parts.0.text');

                    if (! is_string($rawText) || trim($rawText) === '') {
                        throw new AiServiceException(
                            'The AI provider returned an empty response. Please try again.',
                            502,
                            'AI_EMPTY_RESPONSE',
                        );
                    }

                    $parsed = $this->decodeJsonText($rawText);
                    $tokenUsage = [
                        'prompt_tokens' => data_get($json, 'usageMetadata.promptTokenCount'),
                        'candidates_tokens' => data_get($json, 'usageMetadata.candidatesTokenCount'),
                        'total_tokens' => data_get($json, 'usageMetadata.totalTokenCount'),
                    ];

                    return [
                        'parsed' => $parsed,
                        'model' => $model,
                        'token_usage' => array_filter($tokenUsage, fn ($v) => $v !== null),
                    ];
                }

                $status = $response->status();
                if ($status === 429) {
                    if ($attempt <= $maxRetries) {
                        usleep(300_000 * $attempt);
                        continue;
                    }
                    throw new AiServiceException(
                        'AI service rate limit reached. Please wait a minute and try again.',
                        429,
                        'AI_RATE_LIMITED',
                    );
                }

                if ($status >= 500 && $attempt <= $maxRetries) {
                    usleep(300_000 * $attempt);
                    continue;
                }

                Log::warning('Gemini API returned non-success response', [
                    'status' => $status,
                    'model' => $model,
                ]);

                throw new AiServiceException(
                    'The AI service is temporarily unavailable. Please try again shortly.',
                    $status === 401 || $status === 403 ? 503 : 502,
                    'AI_PROVIDER_ERROR',
                );
            } catch (ConnectionException $e) {
                $lastException = $e;
                if ($attempt <= $maxRetries) {
                    usleep(300_000 * $attempt);
                    continue;
                }
                throw new AiServiceException(
                    'Unable to reach the AI service due to a network timeout. Please check connectivity and try again.',
                    504,
                    'AI_TIMEOUT',
                    $e,
                );
            } catch (AiServiceException $e) {
                throw $e;
            } catch (\Throwable $e) {
                Log::error('Unexpected GeminiService failure', ['exception' => $e->getMessage()]);
                throw new AiServiceException(
                    'An unexpected error occurred while processing the AI request.',
                    502,
                    'AI_UNEXPECTED_ERROR',
                    $e,
                );
            }
        }

        throw new AiServiceException(
            'The AI service could not complete your request after retries.',
            503,
            'AI_RETRY_EXHAUSTED',
            $lastException,
        );
    }

    private function decodeJsonText(string $rawText): array
    {
        $clean = trim($rawText);
        // Strip accidental markdown code fences if a model emits them
        if (str_starts_with($clean, '```')) {
            $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean) ?? $clean;
            $clean = preg_replace('/\s*```$/', '', $clean) ?? $clean;
        }

        $decoded = json_decode(trim($clean), true);
        if (! is_array($decoded)) {
            throw new AiServiceException(
                'The AI returned an unreadable response format. Please retry.',
                502,
                'AI_MALFORMED_JSON',
            );
        }

        return $decoded;
    }

    private function validateEvaluationSchema(array $data): array
    {
        $arrayFields = [
            'strengths',
            'weaknesses',
            'opportunities',
            'risks',
            'target_market_suggestions',
            'missing_information',
            'improvement_recommendations',
            'potential_challenges',
        ];

        $validated = [
            'overall_summary' => trim((string) ($data['overall_summary'] ?? '')),
        ];

        if ($validated['overall_summary'] === '') {
            throw new AiServiceException('AI evaluation was incomplete (missing summary). Please retry.', 502, 'AI_INVALID_SCHEMA');
        }

        foreach ($arrayFields as $field) {
            if (! isset($data[$field]) || ! is_array($data[$field])) {
                throw new AiServiceException("AI evaluation was incomplete (missing {$field}). Please retry.", 502, 'AI_INVALID_SCHEMA');
            }
            $validated[$field] = array_values(array_filter(
                array_map(fn ($item) => trim((string) $item), $data[$field]),
                fn ($item) => $item !== '',
            ));
        }

        return $validated;
    }

    private function validatePlanSchema(array $data, string $fallbackBusinessName): array
    {
        $requiredStrings = [
            'executive_summary',
            'business_description',
            'products_services',
            'target_market',
            'marketing_plan',
            'operational_plan',
            'risk_analysis',
        ];

        foreach ($requiredStrings as $field) {
            if (! isset($data[$field]) || ! is_string($data[$field]) || trim($data[$field]) === '') {
                throw new AiServiceException("Generated business plan was incomplete (missing {$field}). Please retry.", 502, 'AI_INVALID_SCHEMA');
            }
        }

        $startupCosts = [];
        if (isset($data['startup_cost_estimates']) && is_array($data['startup_cost_estimates'])) {
            foreach ($data['startup_cost_estimates'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $startupCosts[] = [
                    'item' => trim((string) ($row['item'] ?? 'Estimated Item')),
                    'amount' => max(0, (float) ($row['amount'] ?? 0)),
                    'notes' => trim((string) ($row['notes'] ?? 'Estimate — verify local pricing')),
                ];
            }
        }

        $proj = is_array($data['financial_projections'] ?? null) ? $data['financial_projections'] : [];
        $monthlyEstimates = [];
        foreach (($proj['monthly_estimates'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rev = max(0, (float) ($row['estimated_revenue'] ?? 0));
            $exp = max(0, (float) ($row['estimated_expenses'] ?? 0));
            $monthlyEstimates[] = [
                'period' => trim((string) ($row['period'] ?? 'Estimated Period')),
                'estimated_revenue' => $rev,
                'estimated_expenses' => $exp,
                'estimated_net' => isset($row['estimated_net']) ? (float) $row['estimated_net'] : ($rev - $exp),
            ];
        }

        $defaultDisclaimer = (string) $this->settings->get('advisory_disclaimer', config('negosyo.advisory_disclaimer'));

        return [
            'title' => mb_substr(trim((string) ($data['title'] ?? "Initial Business Plan — {$fallbackBusinessName}")), 0, 180),
            'executive_summary' => trim($data['executive_summary']),
            'business_description' => trim($data['business_description']),
            'products_services' => trim($data['products_services']),
            'target_market' => trim($data['target_market']),
            'marketing_plan' => trim($data['marketing_plan']),
            'operational_plan' => trim($data['operational_plan']),
            'startup_cost_estimates' => $startupCosts,
            'financial_projections' => [
                'disclaimer' => trim((string) ($proj['disclaimer'] ?? 'Illustrative estimates only — not guaranteed income or profit. Verify with actual local prices.')),
                'assumptions' => array_values(array_filter(
                    array_map(fn ($a) => trim((string) $a), (array) ($proj['assumptions'] ?? [])),
                    fn ($a) => $a !== '',
                )),
                'monthly_estimates' => $monthlyEstimates,
            ],
            'risk_analysis' => trim($data['risk_analysis']),
            'assumptions_notes' => trim((string) ($data['assumptions_notes'] ?? $defaultDisclaimer)),
        ];
    }

    /**
     * Build a PII-minimized payload for Gemini (omits name, email, phone, street address).
     */
    private function sanitizedIdeaPayload(BusinessIdea $idea): array
    {
        return [
            'municipality_context' => (string) $this->settings->get('municipality_name', config('negosyo.municipality_name')),
            'business_name' => mb_substr($idea->business_name, 0, 160),
            'category' => $idea->category?->name ?? 'General Small Business',
            'description' => mb_substr($idea->description, 0, 2000),
            'products_services' => mb_substr($idea->products_services, 0, 1500),
            'proposed_location_area' => mb_substr($idea->proposed_location, 0, 180),
            'estimated_starting_capital_php' => (float) $idea->estimated_capital,
            'target_customers' => mb_substr($idea->target_customers, 0, 1000),
            'business_goals' => mb_substr($idea->business_goals, 0, 1000),
        ];
    }

    private function approvedReferenceContext(?string $categorySlug): string
    {
        $docs = AiReferenceDocument::query()
            ->where('is_active', true)
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get(['title', 'category', 'content']);

        if ($docs->isEmpty()) {
            return '';
        }

        return $docs->map(function (AiReferenceDocument $doc) {
            return "- [{$doc->title}]: ".mb_substr($doc->content, 0, 500);
        })->implode("\n");
    }
}
