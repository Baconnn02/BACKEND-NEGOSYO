<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>NegosyoConnect AI — Summary Report</title>
    <style>
        @page { margin: 16mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.5pt; color: #1e293b; }
        h1 { font-size: 16pt; color: #0f4c5c; margin: 0 0 4px 0; }
        .meta { font-size: 8.5pt; color: #64748b; margin-bottom: 14px; }
        .kpi-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .kpi-table td { border: 1px solid #cbd5e1; padding: 8px 10px; background: #f8fafc; width: 20%; }
        .kpi-label { font-size: 8pt; color: #475569; text-transform: uppercase; }
        .kpi-val { font-size: 14pt; font-weight: bold; color: #0f4c5c; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
        table.data th { background: #0f4c5c; color: #fff; text-align: left; padding: 6px; }
        table.data td { border-bottom: 1px solid #e2e8f0; padding: 5px 6px; }
        .text-right { text-align: right; }
    </style>
</head>
<body>
    <h1>NegosyoConnect AI — Entrepreneurship Summary Report</h1>
    <div class="meta">
        {{ $municipalityName }} &bull; Generated {{ $generatedAt }}
        @if(!empty($report['filters']['from']) || !empty($report['filters']['to']))
            &bull; Date Range: {{ $report['filters']['from'] ?? 'Any' }} to {{ $report['filters']['to'] ?? 'Any' }}
        @endif
        @if(!empty($report['filters']['barangay']))
            &bull; Barangay: {{ $report['filters']['barangay'] }}
        @endif
    </div>

    <table class="kpi-table">
        <tr>
            <td><div class="kpi-label">Total Ideas</div><div class="kpi-val">{{ $report['summary']['total_ideas'] }}</div></td>
            <td><div class="kpi-label">Total Plans</div><div class="kpi-val">{{ $report['summary']['total_plans'] }}</div></td>
            <td><div class="kpi-label">Submitted for Guidance</div><div class="kpi-val">{{ $report['summary']['submitted_plans'] }}</div></td>
            <td><div class="kpi-label">Guidance Provided</div><div class="kpi-val">{{ $report['summary']['guidance_provided'] }}</div></td>
            <td><div class="kpi-label">Training Attended</div><div class="kpi-val">{{ $report['summary']['attended_participants'] }}</div></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>ID</th>
                <th>Business Plan</th>
                <th>Category</th>
                <th>Entrepreneur</th>
                <th>Barangay</th>
                <th class="text-right">Est. Capital (PHP)</th>
                <th>Status</th>
                <th>Version</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['plans'] as $row)
                <tr>
                    <td>#{{ $row['id'] }}</td>
                    <td>{{ $row['title'] }}</td>
                    <td>{{ $row['category'] }}</td>
                    <td>{{ $row['entrepreneur'] }}</td>
                    <td>{{ $row['barangay'] }}</td>
                    <td class="text-right">{{ number_format($row['estimated_capital'], 2) }}</td>
                    <td>{{ ucwords(str_replace('_', ' ', $row['status'])) }}</td>
                    <td>v{{ $row['current_version'] }}</td>
                </tr>
            @empty
                <tr><td colspan="8">No records match the selected filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
