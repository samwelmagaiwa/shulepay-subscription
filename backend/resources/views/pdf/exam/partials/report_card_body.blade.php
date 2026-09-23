{{-- One report card. Variables: $card (ExamResultsService::reportCard), $lh (SchoolLetterhead::for). --}}
@php
    $s = $card['summary'];
    $fmt = fn ($n) => $n === null ? '—' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
@endphp

@include('pdf.partials.letterhead', ['lh' => $lh, 'docTitle' => 'Ripoti ya Mtihani', 'compact' => true])

<div class="hr"></div>

<table class="kv">
  <tr>
    <td class="k">Mwanafunzi</td><td class="v">{{ $card['student']['full_name'] }}</td>
    <td class="k">Mtihani</td><td class="v">{{ $card['exam']['name'] }}</td>
  </tr>
  <tr>
    <td class="k">Namba ya Usajili</td><td class="v">{{ $card['student']['admission_number'] ?: '—' }}</td>
    <td class="k">Muhula</td><td class="v">{{ $card['exam']['term'] ?: '—' }}</td>
  </tr>
  <tr>
    <td class="k">Darasa</td><td class="v">{{ $card['student']['class'] }}</td>
    <td class="k">Mwaka wa Masomo</td><td class="v">{{ $card['exam']['academic_year'] ?: '—' }}</td>
  </tr>
</table>

<table class="marks">
  <thead>
    <tr>
      <th>Somo</th>
      <th class="num">Alama</th>
      <th class="num">Daraja</th>
      <th class="num">Nafasi</th>
      <th class="num">Wastani wa Darasa</th>
      <th>Maoni</th>
    </tr>
  </thead>
  <tbody>
    @forelse($card['subjects'] as $row)
      <tr>
        <td>{{ $row['name'] }}</td>
        @if($row['absent'])
          <td class="num absent" colspan="2">Hakufanya mtihani</td>
        @else
          <td class="num">{{ $fmt($row['marks']) }}</td>
          <td class="num grade">{{ $row['grade'] ?? '—' }}</td>
        @endif
        <td class="num">{{ $row['position'] ?? '—' }}</td>
        <td class="num">{{ $fmt($row['class_average']) }}</td>
        <td>{{ $row['remark'] ?? '' }}</td>
      </tr>
    @empty
      <tr><td colspan="6" class="num">Hakuna masomo yaliyowekwa kwa darasa hili.</td></tr>
    @endforelse
  </tbody>
</table>

<table class="summary">
  <tr>
    <td><div class="lbl">Jumla</div><div class="val">{{ $fmt($s['total']) }}</div></td>
    <td><div class="lbl">Wastani</div><div class="val">{{ $fmt($s['average']) }}</div></td>
    <td><div class="lbl">Daraja</div><div class="val">{{ $s['grade'] ?? '—' }}</div></td>
    <td><div class="lbl">Nafasi</div><div class="val">{{ $s['position'] ? $s['position'].' / '.$s['class_size'] : '—' }}</div></td>
    @if($s['total_points'] !== null)
      <td><div class="lbl">Pointi</div><div class="val">{{ $s['total_points'] }}</div></td>
    @endif
  </tr>
</table>
@if($s['remark'])
  <div style="margin-top:6px; font-size:11px;"><b>Maoni ya jumla:</b> {{ $s['remark'] }}</div>
@endif

<table class="legend">
  <thead><tr><th>Daraja</th>@foreach($card['legend'] as $band)<th>{{ $band['grade'] }}</th>@endforeach</tr></thead>
  <tbody>
    <tr><td><b>Alama</b></td>@foreach($card['legend'] as $band)<td>{{ $fmt($band['from']) }} - {{ $fmt($band['to']) }}</td>@endforeach</tr>
    <tr><td><b>Maana</b></td>@foreach($card['legend'] as $band)<td>{{ $band['remark'] ?? '' }}</td>@endforeach</tr>
  </tbody>
</table>

<table class="sign">
  <tr>
    <td><div class="line">Mwalimu wa Darasa</div></td>
    <td><div class="line">Mwalimu Mkuu</div></td>
    <td><div class="line">Mzazi / Mlezi</div></td>
  </tr>
</table>

<div class="footer">Imetolewa {{ now()->format('d/m/Y H:i') }}</div>
