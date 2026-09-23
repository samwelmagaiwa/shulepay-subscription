<!DOCTYPE html>
<html lang="sw">
<head>
<meta charset="UTF-8">
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
    .header { text-align: center; border-bottom: 2px solid #b45309; padding-bottom: 10px; margin-bottom: 16px; }
    .header h1 { font-size: 18px; color: #78350f; }
    .header p  { font-size: 11px; color: #555; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    th { background: #f3f4f6; color: #374151; text-align: left; padding: 5px 8px; font-size: 10px; }
    th:not(:first-child), td:not(:first-child) { text-align: right; }
    td { padding: 4px 8px; border-bottom: 1px solid #e5e7eb; font-size: 10px; }
    tr:nth-child(even) td { background: #fafafa; }
    td.net-positive { color: #065f46; font-weight: bold; }
    td.net-negative { color: #991b1b; font-weight: bold; }
    tr.total-row td { font-weight: bold; background: #fef3c7; border-top: 2px solid #b45309; }
    .footer { margin-top: 20px; font-size: 9px; color: #9ca3af; text-align: center; }
</style>
</head>
<body>

<div class="header">
    <h1>{{ $school?->name ?? 'ShulePay' }}</h1>
    <p>Expenses vs Collections &mdash; {{ $report['year'] }}</p>
    <p>Generated: {{ now()->format('d M Y H:i') }}</p>
</div>

@php
    $months = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    $rows = $report['rows'] ?? [];
    $totalCollections = collect($rows)->sum('collections_cents');
    $totalExpenses = collect($rows)->sum('expenses_cents');
    $totalNet = collect($rows)->sum('net_cents');
@endphp

<table>
    <thead>
        <tr>
            <th>Month</th>
            <th>Collections (TZS)</th>
            <th>Expenses (TZS)</th>
            <th>Net (TZS)</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $r)
        <tr>
            <td>{{ $months[$r['month']] ?? $r['month'] }}</td>
            <td>{{ number_format($r['collections_cents'] / 100, 2) }}</td>
            <td>{{ number_format($r['expenses_cents'] / 100, 2) }}</td>
            <td class="{{ $r['net_cents'] >= 0 ? 'net-positive' : 'net-negative' }}">
                {{ number_format($r['net_cents'] / 100, 2) }}
            </td>
        </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr class="total-row">
            <td>TOTAL</td>
            <td>{{ number_format($totalCollections / 100, 2) }}</td>
            <td>{{ number_format($totalExpenses / 100, 2) }}</td>
            <td>{{ number_format($totalNet / 100, 2) }}</td>
        </tr>
    </tfoot>
</table>

<div class="footer">ShulePay &mdash; Fee Management System</div>
</body>
</html>
