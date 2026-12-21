{{-- Digital CV (Sprint 16A): one template for the PDF and the shared page. Inline styles only (Dompdf). --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $cv['name'] }} · CV</title>
<style>
    body { font-family: Helvetica, Arial, sans-serif; color: #1E2430; font-size: 11pt; line-height: 1.45; margin: 0; background: {{ $print ? '#fff' : '#F5F6F8' }}; }
    .page { max-width: 760px; margin: {{ $print ? '0' : '24px auto' }}; background: #fff; padding: {{ $print ? '28px 34px' : '36px' }}; {{ $print ? '' : 'border-radius: 16px; box-shadow: 0 1px 4px rgba(0,0,0,.08);' }} }
    h1 { font-size: 24pt; margin: 0; }
    .headline { color: #A0521A; font-weight: bold; margin: 2px 0 6px; }
    .meta { color: #5B6575; font-size: 10pt; }
    h2 { font-size: 12pt; text-transform: uppercase; letter-spacing: 1px; color: #A0521A; border-bottom: 1px solid #E5E7EB; padding-bottom: 3px; margin: 18px 0 8px; }
    ul { margin: 0; padding-left: 18px; }
    li { margin-bottom: 3px; }
    .pill { display: inline-block; background: #FFF4E5; border-radius: 10px; padding: 2px 9px; margin: 0 4px 4px 0; font-size: 10pt; }
    .muted { color: #5B6575; font-size: 9.5pt; }
    table { border-collapse: collapse; width: 100%; }
    td { padding: 3px 0; vertical-align: top; }
    .foot { margin-top: 22px; font-size: 8.5pt; color: #8A93A3; }
    a.dl { display: inline-block; margin-top: 12px; background: #1E2430; color: #fff; text-decoration: none; padding: 8px 16px; border-radius: 12px; font-weight: bold; }
</style>
</head>
<body>
<div class="page">
    <h1>{{ $cv['name'] }}</h1>
    @if ($cv['headline'])<p class="headline">{{ $cv['headline'] }}</p>@endif
    <p class="meta">
        {{ $cv['grade'] }}@if ($cv['school']) · {{ $cv['school'] }}@endif
        @if ($cv['contact_email']) · {{ $cv['contact_email'] }}@endif
    </p>
    @if ($cv['about'])
        <h2>About me</h2>
        <p>{{ $cv['about'] }}</p>
    @endif
    @if ($cv['strengths'])
        <h2>Strengths</h2>
        @foreach ($cv['strengths'] as $s)<span class="pill">{{ $s }}</span>@endforeach
    @endif
    @if ($cv['subjects'])
        <h2>Subjects</h2>
        <table>
            @foreach ($cv['subjects'] as $s)
                <tr><td>{{ $s['name'] }}</td><td style="text-align:right">{{ $s['mark'] !== null ? $s['mark'].'%' : '' }}</td></tr>
            @endforeach
        </table>
    @endif
    @if ($cv['projects'])
        <h2>Projects</h2>
        <ul>
            @foreach ($cv['projects'] as $p)
                <li><strong>{{ $p['title'] }}</strong>@if ($p['summary']): {{ $p['summary'] }}@endif @if ($p['done'])<span class="muted">({{ $p['done'] }})</span>@endif</li>
            @endforeach
        </ul>
    @endif
    @if ($cv['activities'])
        <h2>Activities and achievements</h2>
        <ul>
            @foreach ($cv['activities'] as $a)
                <li><strong>{{ $a['title'] }}</strong>@if ($a['where']), {{ $a['where'] }}@endif @if ($a['year'])<span class="muted">({{ $a['year'] }})</span>@endif @if ($a['detail'])<br>{{ $a['detail'] }}@endif</li>
            @endforeach
        </ul>
    @endif
    @if ($cv['badges'])
        <h2>Badges earned on Lumora</h2>
        @foreach ($cv['badges'] as $b)<span class="pill">{{ $b }}</span>@endforeach
    @endif
    @if ($cv['careers'])
        <h2>Careers I'm exploring</h2>
        <p>{{ implode(' · ', $cv['careers']) }}</p>
    @endif
    @php
        $facts = array_filter([
            $cv['milestones']['topics_mastered'] > 0 ? $cv['milestones']['topics_mastered'].' topics mastered' : null,
            $cv['milestones']['challenges'] > 0 ? $cv['milestones']['challenges'].' skill challenges' : null,
            $cv['milestones']['learning_days'] > 0 ? $cv['milestones']['learning_days'].' learning days' : null,
        ]);
    @endphp
    @if ($facts)<p class="muted" style="margin-top:14px">On Lumora: {{ implode(' · ', $facts) }}</p>@endif
    <p class="foot">Made with Lumora · updated {{ $cv['updated'] }}</p>
    @isset($pdfUrl)<a class="dl" href="{{ $pdfUrl }}">Download PDF</a>@endisset
</div>
</body>
</html>
