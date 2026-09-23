{{--
  Class results summary. Variables: $results (ExamResultsService::classResults),
  $lh (SchoolLetterhead::for). Landscape A4.
--}}
<!DOCTYPE html>
<html lang="sw">
<head>
<meta charset="utf-8">
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; padding: 20px 24px; }
  .hr { border-top: 1px dashed #555; margin: 7px 0; }
  table { width: 100%; border-collapse: collapse; }
  table.meta td { font-size: 11px; padding: 2px 0; }
  table.grid { margin-top: 6px; }
  table.grid th { font-size: 8.5px; text-transform: uppercase; background: #eef6f1; border: 1px solid #b7d3c2; padding: 4px 3px; text-align: center; }
  table.grid td { font-size: 9.5px; border: 1px solid #cfd8d3; padding: 3px; text-align: center; }
  table.grid td.name { text-align: left; }
  table.grid tr.stats td { background: #f6f6f6; font-weight: bold; }
  .absent { color: #b45309; font-style: italic; }
  .dist { margin-top: 8px; font-size: 10px; }
  .footer { font-size: 9px; color: #888; text-align: center; margin-top: 10px; }
</style>
</head>
<body>
@php
    $fmt = fn ($n) => $n === null ? '—' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    $exam = $results['exam'];
    $sum = $results['summary'];
@endphp

@include('pdf.partials.letterhead', ['lh' => $lh, 'docTitle' => 'Matokeo ya Darasa', 'compact' => true])

<div class="hr"></div>
<table class="meta">
  <tr>
    <td><b>Mtihani:</b> {{ $exam['name'] }}</td>
    <td><b>Darasa:</b> {{ $results['class']['label'] }}</td>
    <td><b>Muhula:</b> {{ $exam['term'] ?: '—' }}</td>
    <td><b>Mwaka:</b> {{ $exam['academic_year'] ?: '—' }}</td>
    <td><b>Wanafunzi:</b> {{ $sum['class_size'] }}</td>
    <td><b>Wastani wa Darasa:</b> {{ $fmt($sum['class_average']) }}</td>
  </tr>
</table>

<table class="grid">
  <thead>
    <tr>
      <th>#</th>
      <th>Jina</th>
      @foreach($results['subjects'] as $subject)
        <th>{{ $subject['code'] ?: $subject['name'] }}</th>
      @endforeach
      <th>Jumla</th>
      <th>Wastani</th>
      <th>Daraja</th>
    </tr>
  </thead>
  <tbody>
    @foreach($results['rows'] as $row)
      <tr>
        <td>{{ $row['position'] ?? '—' }}</td>
        <td class="name">{{ $row['full_name'] }}</td>
        @foreach($results['subjects'] as $subject)
          @php $cell = $row['cells'][$subject['id']]; @endphp
          @if($cell['absent'])
            <td class="absent">Abs</td>
          @else
            <td>{{ $cell['marks'] === null ? '—' : $fmt($cell['marks']).' '.$cell['grade'] }}</td>
          @endif
        @endforeach
        <td><b>{{ $fmt($row['total']) }}</b></td>
        <td>{{ $fmt($row['average']) }}</td>
        <td><b>{{ $row['grade'] ?? '—' }}</b></td>
      </tr>
    @endforeach
    <tr class="stats">
      <td colspan="2" style="text-align:left;">Wastani wa somo</td>
      @foreach($results['subjects'] as $subject)
        <td>{{ $fmt($subject['average']) }}</td>
      @endforeach
      <td colspan="3"></td>
    </tr>
  </tbody>
</table>

<div class="dist">
  <b>Mgawanyo wa madaraja:</b>
  @foreach($sum['grade_distribution'] as $grade => $count)
    {{ $grade }}: {{ $count }}@if(! $loop->last) &nbsp;|&nbsp; @endif
  @endforeach
</div>

<div class="footer">Imetolewa {{ now()->format('d/m/Y H:i') }}</div>
</body>
</html>
