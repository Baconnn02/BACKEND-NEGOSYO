<?php

return [
    'frontend_url' => rtrim((string) env('FRONTEND_URL', env('APP_URL', '')), '/'),
    'municipality_name' => env('NEGOSYO_MUNICIPALITY_NAME', 'Municipality of Tagoloan'),
    'municipal_review_enabled' => filter_var(env('NEGOSYO_MUNICIPAL_REVIEW_ENABLED', true), FILTER_VALIDATE_BOOL),
    'require_email_verification' => filter_var(env('NEGOSYO_REQUIRE_EMAIL_VERIFICATION', false), FILTER_VALIDATE_BOOL),
    'advisory_disclaimer' => 'AI evaluations and generated business plans are advisory drafts intended to assist planning. They do not guarantee business profitability, loan approval, market demand, or legal compliance. Please verify all estimates, local prices, and regulatory requirements with appropriate authorities.',
    'municipal_disclaimer' => 'Municipal guidance through NegosyoConnect AI is an optional advisory review workflow and does not constitute official business permit issuance, municipal endorsement, DTI/SEC registration, or loan approval.',
    'barangays' => [
        'Baluarte',
        'Casinglot',
        'Gracia',
        'Mohon',
        'Natumolan',
        'Poblacion',
        'Rosario',
        'Santa Ana',
        'Santa Cruz',
        'Sugbongcogon',
    ],
];
