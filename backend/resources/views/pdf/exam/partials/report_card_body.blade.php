{{-- One report card. Variables: $card (ExamResultsService::reportCard), $lh (SchoolLetterhead::for). --}}
@php
    $s = $card['summary'];
    $fmt = fn ($n) => $n === null ? '—' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
@endphp

@include('pdf.partials.letterhead', ['lh' => $lh, 'docTitle' => __('exam.card.title'), 'compact' => true])

<div class="hr"></div>

<table class="kv">
  <tr>
    <td class="k">{{ __('exam.card.student') }}</td><td class="v">{{ $card['student']['full_name'] }}</td>
    <td class="k">{{ __('exam.card.exam') }}</td><td class="v">{{ $card['exam']['name'] }}</td>
  </tr>
  <tr>
    <td class="k">{{ __('exam.card.admission_no') }}</td><td class="v">{{ $card['student']['admission_number'] ?: '—' }}</td>
    <td class="k">{{ __('exam.card.term') }}</td><td class="v">{{ $card['exam']['term'] ?: '—' }}</td>
  </tr>
  <tr>
    <td class="k">{{ __('exam.card.class') }}</td><td class="v">{{ $card['student']['class'] }}</td>
    <td class="k">{{ __('exam.card.academic_year') }}</td><td class="v">{{ $card['exam']['academic_year'] ?: '—' }}</td>
  </tr>
</table>

<table class="marks">
  <thead>
    <tr>
      <th>{{ __('exam.card.subject') }}</th>
      <th class="num">{{ __('exam.card.marks') }}</th>
      <th class="num">{{ __('exam.card.grade') }}</th>
      <th class="num">{{ __('exam.card.position') }}</th>
      <th class="num">{{ __('exam.card.class_average') }}</th>
      <th>{{ __('exam.card.remarks') }}</th>
    </tr>
  </thead>
  <tbody>
    @forelse($card['subjects'] as $row)
      <tr>
        <td>{{ $row['name'] }}</td>
        @if($row['absent'])
          <td class="num absent" colspan="2">{{ __('exam.card.absent') }}</td>
        @else
          <td class="num">{{ $fmt($row['marks']) }}</td>
          <td class="num grade">{{ $row['grade'] ?? '—' }}</td>
        @endif
        <td class="num">{{ $row['position'] ?? '—' }}</td>
        <td class="num">{{ $fmt($row['class_average']) }}</td>
        <td>{{ $row['remark'] ?? '' }}</td>
      </tr>
    @empty
      <tr><td colspan="6" class="num">{{ __('exam.card.no_subjects') }}</td></tr>
    @endforelse
  </tbody>
</table>

<table class="summary">
  <tr>
    <td><div class="lbl">{{ __('exam.card.total') }}</div><div class="val">{{ $fmt($s['total']) }}</div></td>
    <td><div class="lbl">{{ __('exam.card.average') }}</div><div class="val">{{ $fmt($s['average']) }}</div></td>
    <td><div class="lbl">{{ __('exam.card.grade') }}</div><div class="val">{{ $s['grade'] ?? '—' }}</div></td>
    <td><div class="lbl">{{ __('exam.card.position') }}</div><div class="val">{{ $s['position'] ? $s['position'].' / '.$s['class_size'] : '—' }}</div></td>
    @if($s['total_points'] !== null)
      <td><div class="lbl">{{ __('exam.card.points') }}</div><div class="val">{{ $s['total_points'] }}</div></td>
    @endif
  </tr>
</table>
@if($s['remark'])
  <div style="margin-top:6px; font-size:11px;"><b>{{ __('exam.card.overall_remark') }}</b> {{ $s['remark'] }}</div>
@endif

<table class="legend">
  <thead><tr><th>{{ __('exam.card.grade') }}</th>@foreach($card['legend'] as $band)<th>{{ $band['grade'] }}</th>@endforeach</tr></thead>
  <tbody>
    <tr><td><b>{{ __('exam.card.legend_marks') }}</b></td>@foreach($card['legend'] as $band)<td>{{ $fmt($band['from']) }} - {{ $fmt($band['to']) }}</td>@endforeach</tr>
    <tr><td><b>{{ __('exam.card.legend_meaning') }}</b></td>@foreach($card['legend'] as $band)<td>{{ $band['remark'] ?? '' }}</td>@endforeach</tr>
  </tbody>
</table>

<table class="sign">
  <tr>
    <td><div class="line">{{ __('exam.card.sign_class_teacher') }}</div></td>
    <td><div class="line">{{ __('exam.card.sign_head') }}</div></td>
    <td><div class="line">{{ __('exam.card.sign_parent') }}</div></td>
  </tr>
</table>

<div class="footer">{{ __('exam.generated', ['date' => now()->format('d/m/Y H:i')]) }}</div>
