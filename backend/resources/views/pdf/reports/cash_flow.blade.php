<!DOCTYPE html>
<html lang="sw">
<head>
<meta charset="UTF-8">
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
    .header { text-align: center; border-bottom: 2px solid #0369a1; padding-bottom: 10px; margin-bottom: 20px; }
    .header h1 { font-size: 18px; color: #075985; }
    .header p  { font-size: 11px; color: #555; }
    .statement { max-width: 560px; margin: 0 auto; }
    .section-title {
        font-size: 12px; font-weight: bold; color: #fff;
        background: #075985; padding: 6px 10px; margin: 16px 0 0;
        border-radius: 3px 3px 0 0;
    }
    table { width: 100%; border-collapse: collapse; border: 1px solid #e0f2fe; margin-bottom: 0; }
    tr td { padding: 5px 10px; border-bottom: 1px solid #e0f2fe; font-size: 10px; }
    tr td:last-child { text-align: right; }
    tr.subtotal td { font-weight: bold; background: #f0f9ff; }
    tr.net-change td { font-size: 14px; font-weight: bold; }
    tr.net-change.positive td { background: #d1fae5; color: #065f46; }
    tr.net-change.negative td { background: #fee2e2; color: #991b1b; }
    .footer { margin-top: 30px; font-size: 9px; color: #9ca3af; text-align: center; }
</style>
</head>
<body>

<div class="header">
    <h1>{{ $school?->name ?? 'ShulePay' }}</h1>
    <p>Cash Flow Statement</p>
    <p>Period: {{ $report['period']['from'] }} to {{ $report['period']['to'] }}</p>
    <p>Generated: {{ now()->format('d M Y H:i') }}</p>
</div>

<div class="statement">
    {{-- OPERATING ACTIVITIES --}}
    <div class="section-title">OPERATING ACTIVITIES</div>
    <table>
        <tr>
            <td>Fee Collections</td>
            <td>TZS {{ number_format($report['operating']['fee_collections'] / 100, 2) }}</td>
        </tr>
        <tr>
            <td>Expense Payments</td>
            <td>({{ number_format($report['operating']['expense_payments'] / 100, 2) }})</td>
        </tr>
        <tr>
            <td>Payroll Payments</td>
            <td>({{ number_format($report['operating']['payroll_payments'] / 100, 2) }})</td>
        </tr>
        <tr>
            <td>Supplier Payments</td>
            <td>({{ number_format($report['operating']['supplier_payments'] / 100, 2) }})</td>
        </tr>
        <tr class="subtotal">
            <td>Net Cash from Operating Activities</td>
            <td>TZS {{ number_format($report['operating']['net'] / 100, 2) }}</td>
        </tr>
    </table>

    {{-- INVESTING ACTIVITIES --}}
    <div class="section-title">INVESTING ACTIVITIES</div>
    <table>
        <tr>
            <td>Asset Purchases</td>
            <td>({{ number_format($report['investing']['asset_purchases'] / 100, 2) }})</td>
        </tr>
        <tr class="subtotal">
            <td>Net Cash from Investing Activities</td>
            <td>TZS {{ number_format($report['investing']['net'] / 100, 2) }}</td>
        </tr>
    </table>

    {{-- NET CHANGE --}}
    <table style="margin-top: 16px;">
        @php $net = $report['net_change_cents']; @endphp
        <tr class="net-change {{ $net >= 0 ? 'positive' : 'negative' }}">
            <td>{{ $net >= 0 ? 'NET INCREASE IN CASH' : 'NET DECREASE IN CASH' }}</td>
            <td>TZS {{ number_format(abs($net) / 100, 2) }}</td>
        </tr>
    </table>
</div>

<div class="footer">ShulePay &mdash; Fee Management System</div>
</body>
</html>
