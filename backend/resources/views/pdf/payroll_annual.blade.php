{{-- Annual Earnings Statement — A4 Portrait --}}
@php
    $m = fn ($cents) => 'TZS ' . number_format(((int)$cents) / 100, 0, '.', ',');
    $months = ['','Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1a1a1a; margin: 0; padding: 20px; }
  .school { font-size: 14px; font-weight: bold; color: #1a4d2e; }
  .subtitle { font-size: 9px; color: #666; }
  table { width: 100%; border-collapse: collapse; margin-top: 8px; }
  th { background: #1a4d2e; color: #fff; padding: 5px 8px; text-align: left; font-size: 9px; }
  td { padding: 5px 8px; border-bottom: 1px solid #e0e0e0; }
  tr:nth-child(even) td { background: #f5f9f5; }
  .right { text-align: right; }
  .total-row td { font-weight: bold; background: #d4edda !important; border-top: 2px solid #1a4d2e; }
  .section-title { font-weight: bold; font-size: 11px; color: #1a4d2e; margin-top: 14px; margin-bottom: 4px; border-bottom: 2px solid #1a4d2e; padding-bottom: 2px; }
  .info-table td { padding: 4px 0; }
  .footer { margin-top: 20px; font-size: 8px; color: #999; text-align: center; border-top: 1px solid #ddd; padding-top: 6px; }
</style>
</head>
<body>

<table style="border-collapse:collapse; width:100%; margin-top:0;">
  <tr>
    <td style="width:65%">
      <div class="school">{{ $school?->name ?? 'School' }}</div>
      <div class="subtitle">Annual Earnings Statement — {{ $year }}</div>
    </td>
    <td style="width:35%; text-align:right; vertical-align:top">
      <div style="font-weight:bold; font-size:12px; color:#1a4d2e;">ANNUAL EARNINGS STATEMENT</div>
      <div class="subtitle">Period: 01 Jan {{ $year }} – 31 Dec {{ $year }}</div>
      <div class="subtitle">Generated: {{ now()->format('d M Y') }}</div>
    </td>
  </tr>
</table>

<hr style="border:none; border-top:2px solid #1a4d2e; margin:8px 0;">

{{-- Employee details --}}
<div class="section-title">Employee Information</div>
<table class="info-table" style="width:100%; border-collapse:collapse;">
  <tr>
    <td style="width:50%">
      <table style="width:100%; border-collapse:collapse;">
        <tr><td style="color:#666; width:35%">Name</td><td><strong>{{ $employee->full_name }}</strong></td></tr>
        <tr><td style="color:#666">Staff No.</td><td>{{ $employee->staff_number }}</td></tr>
        <tr><td style="color:#666">Department</td><td>{{ $employee->department ?? '—' }}</td></tr>
      </table>
    </td>
    <td style="width:50%">
      <table style="width:100%; border-collapse:collapse;">
        <tr><td style="color:#666; width:35%">Role</td><td>{{ $employee->role ?? '—' }}</td></tr>
        <tr><td style="color:#666">Hire Date</td><td>{{ $employee->hire_date?->format('d M Y') ?? '—' }}</td></tr>
        <tr><td style="color:#666">Status</td><td>{{ ucfirst($employee->status) }}</td></tr>
      </table>
    </td>
  </tr>
</table>

{{-- Monthly breakdown --}}
<div class="section-title">Monthly Earnings Breakdown</div>
<table>
  <thead>
    <tr>
      <th>Month</th>
      <th class="right">Basic</th>
      <th class="right">Allow.</th>
      <th class="right">Gross</th>
      <th class="right">PAYE</th>
      <th class="right">NSSF (Emp)</th>
      <th class="right">Total Ded.</th>
      <th class="right">Net Pay</th>
      <th>Status</th>
    </tr>
  </thead>
  <tbody>
    @foreach ($entries as $e)
    @php $gross = $e->getRawOriginal('basic_salary_cents') + $e->getRawOriginal('allowances_cents'); @endphp
    <tr>
      <td>{{ $months[$e->month] }}</td>
      <td class="right">{{ $m($e->getRawOriginal('basic_salary_cents')) }}</td>
      <td class="right">{{ $m($e->getRawOriginal('allowances_cents')) }}</td>
      <td class="right">{{ $m($gross) }}</td>
      <td class="right">{{ $m($e->getRawOriginal('paye_cents') ?? 0) }}</td>
      <td class="right">{{ $m($e->getRawOriginal('nssf_employee_cents') ?? 0) }}</td>
      <td class="right">{{ $m($e->getRawOriginal('deductions_cents')) }}</td>
      <td class="right"><strong>{{ $m($e->getRawOriginal('net_salary_cents')) }}</strong></td>
      <td>{{ ucfirst($e->status) }}</td>
    </tr>
    @endforeach

    @if ($entries->isEmpty())
    <tr><td colspan="9" style="text-align:center; color:#999; padding:12px;">No payroll records for {{ $year }}</td></tr>
    @endif

    <tr class="total-row">
      <td>ANNUAL TOTALS</td>
      <td class="right">{{ $m($totals['basic']) }}</td>
      <td class="right">{{ $m($totals['allowances']) }}</td>
      <td class="right">{{ $m($totals['basic'] + $totals['allowances']) }}</td>
      <td class="right">{{ $m($totals['paye']) }}</td>
      <td class="right">{{ $m($totals['nssf_employee']) }}</td>
      <td class="right">{{ $m($totals['basic'] + $totals['allowances'] - $totals['net']) }}</td>
      <td class="right">{{ $m($totals['net']) }}</td>
      <td></td>
    </tr>
  </tbody>
</table>

{{-- Annual statutory summary --}}
<div class="section-title" style="margin-top:14px;">Annual Statutory Deductions Summary</div>
<table style="width:50%">
  <tr><th>Deduction</th><th class="right">Annual Total</th></tr>
  <tr><td>PAYE (Income Tax)</td><td class="right">{{ $m($totals['paye']) }}</td></tr>
  <tr><td>NSSF (Employee)</td><td class="right">{{ $m($totals['nssf_employee']) }}</td></tr>
  <tr class="total-row"><td>Total Employee Deductions</td><td class="right">{{ $m($totals['basic'] + $totals['allowances'] - $totals['net']) }}</td></tr>
</table>

<div class="section-title" style="margin-top:10px;">Employer Contributions (Informational)</div>
<table style="width:50%">
  <tr><th>Contribution</th><th class="right">Annual Total</th></tr>
  <tr><td>NSSF (Employer)</td><td class="right">{{ $m($totals['nssf_employer']) }}</td></tr>
  <tr><td>WCF</td><td class="right">{{ $m($totals['wcf']) }}</td></tr>
  <tr><td>SDL</td><td class="right">{{ $m($totals['sdl']) }}</td></tr>
  <tr class="total-row"><td>Total Employer Contributions</td><td class="right">{{ $m($totals['nssf_employer'] + $totals['wcf'] + $totals['sdl']) }}</td></tr>
</table>

{{-- Signature --}}
<table style="width:100%; margin-top:30px; border-collapse:collapse;">
  <tr>
    <td style="width:40%; text-align:center;">
      <div style="border-top:1px solid #999; padding-top:4px; color:#666; font-size:9px;">Employee Signature</div>
    </td>
    <td style="width:20%"></td>
    <td style="width:40%; text-align:center;">
      <div style="border-top:1px solid #999; padding-top:4px; color:#666; font-size:9px;">Authorized Signatory</div>
    </td>
  </tr>
</table>

<div class="footer">
  ShulePay Payroll System &mdash; Annual Statement {{ $year }} &mdash; CONFIDENTIAL &mdash; Generated {{ now()->format('d M Y H:i') }}
</div>
</body>
</html>
