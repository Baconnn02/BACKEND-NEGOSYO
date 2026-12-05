<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $plan->title }}</title>
    <style>
        @page { margin: 22mm 18mm; }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 10.5pt;
            line-height: 1.5;
            color: #1e293b;
        }
        .header {
            border-bottom: 2px solid #0f4c5c;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .brand {
            font-size: 9pt;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #0f4c5c;
            font-weight: bold;
        }
        h1 {
            font-size: 18pt;
            color: #0f172a;
            margin: 6px 0 4px 0;
        }
        .meta {
            font-size: 9pt;
            color: #475569;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin: 14px 0 18px 0;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }
        .meta-grid td {
            padding: 7px 10px;
            font-size: 9.5pt;
            border-bottom: 1px solid #e2e8f0;
        }
        .meta-label {
            font-weight: bold;
            color: #334155;
            width: 24%;
        }
        .notice {
            background: #fffbeb;
            border-left: 4px solid #d97706;
            padding: 9px 12px;
            font-size: 8.8pt;
            color: #78350f;
            margin-bottom: 18px;
        }
        h2 {
            font-size: 12.5pt;
            color: #0f4c5c;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 4px;
            margin-top: 18px;
            margin-bottom: 8px;
            page-break-after: avoid;
        }
        p {
            margin: 0 0 10px 0;
            white-space: pre-line;
        }
        table.data {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 14px 0;
            font-size: 9.2pt;
            page-break-inside: auto;
        }
        table.data tr {
            page-break-inside: avoid;
            page-break-after: auto;
        }
        table.data thead {
            display: table-header-group;
        }
        table.data th {
            background: #0f4c5c;
            color: #ffffff;
            text-align: left;
            padding: 7px 8px;
            font-weight: bold;
        }
        table.data td {
            padding: 6px 8px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        table.data tr.total-row td {
            font-weight: bold;
            background: #f1f5f9;
            border-top: 1.5px solid #94a3b8;
        }
        .text-right { text-align: right; }
        ul { margin: 6px 0 10px 18px; padding: 0; }
        li { margin-bottom: 4px; }
        .footer-box {
            margin-top: 24px;
            padding-top: 10px;
            border-top: 1px solid #cbd5e1;
            font-size: 8.5pt;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">NegosyoConnect AI &bull; {{ $municipalityName }}</div>
        <h1>{{ $plan->title }}</h1>
        <div class="meta">
            Version {{ $plan->current_version }} &bull; Status: {{ ucwords(str_replace('_', ' ', $plan->status->value ?? (string) $plan->status)) }} &bull; Exported {{ $generatedAt }}
        </div>
    </div>

    <div class="notice">
        <strong>Advisory Draft Notice:</strong> {{ $advisoryDisclaimer }}
    </div>

    <table class="meta-grid">
        <tr>
            <td class="meta-label">Entrepreneur</td>
            <td>{{ $plan->user?->name ?? 'N/A' }}</td>
            <td class="meta-label">Barangay / Area</td>
            <td>{{ $plan->user?->entrepreneurProfile?->barangay ?? $plan->businessIdea?->proposed_location ?? 'N/A' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Business Concept</td>
            <td>{{ $plan->businessIdea?->business_name ?? 'N/A' }}</td>
            <td class="meta-label">Category</td>
            <td>{{ $plan->businessIdea?->category?->name ?? 'General' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Proposed Location</td>
            <td>{{ $plan->businessIdea?->proposed_location ?? 'N/A' }}</td>
            <td class="meta-label">Stated Capital</td>
            <td>PHP {{ number_format((float) ($plan->businessIdea?->estimated_capital ?? 0), 2) }}</td>
        </tr>
    </table>

    <h2>1. Executive Summary</h2>
    <p>{{ $plan->executive_summary ?: 'Not yet provided.' }}</p>

    <h2>2. Business Description</h2>
    <p>{{ $plan->business_description ?: 'Not yet provided.' }}</p>

    <h2>3. Products and Services</h2>
    <p>{{ $plan->products_services ?: 'Not yet provided.' }}</p>

    <h2>4. Target Market</h2>
    <p>{{ $plan->target_market ?: 'Not yet provided.' }}</p>

    <h2>5. Marketing Plan</h2>
    <p>{{ $plan->marketing_plan ?: 'Not yet provided.' }}</p>

    <h2>6. Operational Plan</h2>
    <p>{{ $plan->operational_plan ?: 'Not yet provided.' }}</p>

    <h2>7. Startup Cost Estimates (Illustrative — Verify Locally)</h2>
    @if(!empty($plan->startup_cost_estimates))
        <table class="data">
            <thead>
                <tr>
                    <th style="width: 42%;">Cost Item</th>
                    <th style="width: 22%;" class="text-right">Estimated Amount (PHP)</th>
                    <th style="width: 36%;">Notes / Verification Needed</th>
                </tr>
            </thead>
            <tbody>
                @foreach($plan->startup_cost_estimates as $row)
                    <tr>
                        <td>{{ $row['item'] ?? '' }}</td>
                        <td class="text-right">{{ number_format((float) ($row['amount'] ?? 0), 2) }}</td>
                        <td>{{ $row['notes'] ?? '' }}</td>
                    </tr>
                @endforeach
                <tr class="total-row">
                    <td>Total Estimated Startup Costs</td>
                    <td class="text-right">PHP {{ number_format($startupTotal, 2) }}</td>
                    <td>Confirm actual supplier quotes &amp; local fees</td>
                </tr>
            </tbody>
        </table>
    @else
        <p>No startup cost items recorded yet.</p>
    @endif

    <h2>8. Basic Financial Projections (Illustrative Estimates Only)</h2>
    @php
        $proj = $plan->financial_projections ?? [];
        $assumptions = $proj['assumptions'] ?? [];
        $monthly = $proj['monthly_estimates'] ?? [];
    @endphp
    @if(!empty($proj['disclaimer']))
        <p><em>{{ $proj['disclaimer'] }}</em></p>
    @endif
    @if(!empty($assumptions))
        <p><strong>Key Planning Assumptions:</strong></p>
        <ul>
            @foreach($assumptions as $assumption)
                <li>{{ $assumption }}</li>
            @endforeach
        </ul>
    @endif
    @if(!empty($monthly))
        <table class="data">
            <thead>
                <tr>
                    <th>Period</th>
                    <th class="text-right">Est. Revenue (PHP)</th>
                    <th class="text-right">Est. Expenses (PHP)</th>
                    <th class="text-right">Est. Net (PHP)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($monthly as $row)
                    <tr>
                        <td>{{ $row['period'] ?? '' }}</td>
                        <td class="text-right">{{ number_format((float) ($row['estimated_revenue'] ?? 0), 2) }}</td>
                        <td class="text-right">{{ number_format((float) ($row['estimated_expenses'] ?? 0), 2) }}</td>
                        <td class="text-right">{{ number_format((float) ($row['estimated_net'] ?? 0), 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p>No financial projection table recorded yet.</p>
    @endif

    <h2>9. Risk Analysis &amp; Mitigation</h2>
    <p>{{ $plan->risk_analysis ?: 'Not yet provided.' }}</p>

    <h2>10. Assumptions &amp; Verification Notes</h2>
    <p>{{ $plan->assumptions_notes ?: 'Verify all local supplier prices, market demand, and applicable regulatory requirements before making commitments.' }}</p>

    @if($plan->latestReview && $plan->latestReview->comments)
        <h2>Municipal Advisory Guidance Notes</h2>
        <p><strong>Review Status:</strong> {{ ucwords(str_replace('_', ' ', $plan->latestReview->status->value ?? (string) $plan->latestReview->status)) }}</p>
        <p>{{ $plan->latestReview->comments }}</p>
        @if($plan->latestReview->recommendations)
            <p><strong>Recommendations:</strong> {{ $plan->latestReview->recommendations }}</p>
        @endif
    @endif

    <div class="footer-box">
        {{ $municipalDisclaimer }}<br>
        Generated by NegosyoConnect AI &bull; Document ID #{{ $plan->id }} &bull; Version {{ $plan->current_version }}
    </div>
</body>
</html>
