{{-- Delivery dossier index (DeliveryDossierService::build): cover, completeness, and the seven sections. --}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ __('Delivery dossier') }} {{ $project->code }}</title>
    <style>
        @page { margin: 16mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #111; }
        h1 { font-size: 18pt; margin: 0 0 2mm; }
        h2 { font-size: 12pt; margin: 6mm 0 2mm; border-bottom: 0.4mm solid #111; padding-bottom: 1mm; }
        h3 { font-size: 9.5pt; margin: 3mm 0 1mm; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 2mm; }
        th, td { border: 0.2mm solid #999; padding: 1mm 1.5mm; text-align: left; vertical-align: top; }
        th { background: #eee; }
        .muted { color: #555; }
        .gap { color: #a12; }
        .ok { color: #176; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <h1>{{ __('Delivery dossier') }} — {{ $project->code }}</h1>
    <p>{{ $project->name }}@if($project->vessel) · {{ $project->vessel->displayName() }}@endif</p>
    <p class="muted">{{ __('Generated :at', ['at' => $generatedAt->format('Y-m-d H:i')]) }}</p>

    <h2>{{ __('Completeness') }}</h2>
    <table>
        <tr><th>{{ __('Section') }}</th><th>{{ __('Entries') }}</th><th>{{ __('Open points') }}</th></tr>
        @foreach($sections as $section)
            <tr>
                <td>{{ __($section['title']) }}</td>
                <td>{{ $section['count'] }}</td>
                <td>@forelse($section['gaps'] as $gap)<div class="gap">{{ $gap }}</div>@empty<span class="ok">{{ __('Complete') }}</span>@endforelse</td>
            </tr>
        @endforeach
    </table>
    @if($problems)
        <p class="gap"><strong>{{ __('Not ready for delivery:') }}</strong> {{ implode(' ', $problems) }}</p>
    @else
        <p class="ok"><strong>{{ __('Ready for delivery.') }}</strong></p>
    @endif

    {{-- 1 --}}
    <h2 class="page-break">{{ __($sections[0]['title']) }}</h2>
    @foreach($sections[0]['rows'] as $unit)
        <h3>{{ $unit['unit'] }} <span class="muted">{{ $unit['name'] }}</span></h3>
        <table>
            <tr><th>{{ __('Lot') }}</th><th>{{ __('Heat no.') }}</th><th>{{ __('Certificate') }}</th><th>{{ __('File') }}</th></tr>
            @forelse($unit['heats'] as $heat)
                <tr><td>{{ $heat['lot'] }}</td><td>{{ $heat['heat'] ?? '—' }}</td><td>{{ $heat['certificate'] ?? '—' }}</td><td>{!! $heat['attachment'] ? e($heat['attachment']->original_name) : '<span class="gap">'.e(__('missing')).'</span>' !!}</td></tr>
            @empty
                <tr><td colspan="4" class="muted">{{ __('No traced steel.') }}</td></tr>
            @endforelse
        </table>
    @endforeach

    {{-- 2 --}}
    <h2 class="page-break">{{ __($sections[1]['title']) }}</h2>
    <h3>{{ __('Welding procedure specifications') }}</h3>
    <table>
        <tr><th>{{ __('WPS') }}</th><th>{{ __('Process') }}</th><th>{{ __('Joint') }}</th><th>{{ __('Status') }}</th><th>{{ __('Class approval') }}</th></tr>
        @foreach($sections[1]['rows']['wps'] as $w)
            <tr><td>{{ $w['label'] }}</td><td>{{ $w['process'] }}</td><td>{{ $w['joint_type'] }}</td><td>{{ $w['status'] }}</td><td>{{ $w['class_approval'] ?? '—' }}</td></tr>
        @endforeach
    </table>
    <h3>{{ __('Welders and qualification scopes') }}</h3>
    <table>
        <tr><th>{{ __('Welder') }}</th><th>{{ __('Scopes') }}</th></tr>
        @foreach($sections[1]['rows']['welders'] as $w)
            <tr><td>{{ $w['code'] }} {{ $w['name'] }}</td><td>@foreach($w['scopes'] as $s)<div>{{ $s }}</div>@endforeach</td></tr>
        @endforeach
    </table>
    <h3>{{ __('NDT summary') }} <span class="muted">({{ __(':n weld joints, :r repairs', ['n' => $sections[1]['rows']['joints'], 'r' => $sections[1]['rows']['repairs']]) }})</span></h3>
    <table>
        <tr><th>{{ __('Method') }}</th><th>{{ __('Joints requiring it') }}</th><th>{{ __('Joints examined') }}</th><th>{{ __('Rejected examinations') }}</th></tr>
        @foreach($sections[1]['rows']['ndt'] as $n)
            <tr><td>{{ $n['method'] }}</td><td>{{ $n['required'] }}</td><td>{{ $n['examined'] }}</td><td>{{ $n['rejected'] }}</td></tr>
        @endforeach
    </table>

    {{-- 3 --}}
    <h2>{{ __($sections[2]['title']) }}</h2>
    <table>
        <tr><th>{{ __('Unit') }}</th><th>{{ __('Stage') }}</th><th>{{ __('Measured') }}</th><th>{{ __('Report') }}</th><th>{{ __('Points') }}</th><th>{{ __('Out of tolerance') }}</th><th>{{ __('Completed') }}</th></tr>
        @foreach($sections[2]['rows'] as $d)
            <tr><td>{{ $d['unit'] }}</td><td>{{ $d['stage'] }}</td><td>{{ $d['measured_at'] }}</td><td>{{ $d['report_ref'] ?? '—' }}</td><td>{{ $d['points'] }}</td><td>{{ $d['out'] }}</td><td>{{ $d['completed'] ?? '—' }}</td></tr>
        @endforeach
    </table>

    {{-- 4 --}}
    <h2 class="page-break">{{ __($sections[3]['title']) }}</h2>
    <table>
        <tr><th>{{ __('Request') }}</th><th>{{ __('Item') }}</th><th>{{ __('Scope') }}</th><th>{{ __('Date') }}</th><th>{{ __('Sign-offs') }}</th></tr>
        @foreach($sections[3]['rows'] as $r)
            <tr>
                <td>{{ $r['request_no'] }}</td><td>{{ $r['template'] }} · {{ $r['item'] }}</td><td>{{ $r['scope'] ?: ($r['location'] ?? '—') }}</td><td>{{ $r['requested_for'] }}</td>
                <td>@foreach($r['parties'] as $p)<div>{{ __(['yard_qc' => 'Yard QC', 'owner' => 'Owner', 'class' => 'Class'][$p['party']] ?? $p['party']) }}: {{ $p['result'] ?? __('not signed') }}@if($p['signed_by']) — {{ $p['signed_by'] }} {{ $p['signed_at'] }}@endif</div>@endforeach</td>
            </tr>
        @endforeach
    </table>

    {{-- 5 --}}
    <h2 class="page-break">{{ __($sections[4]['title']) }}</h2>
    <table>
        <tr><th>{{ __('Tag') }}</th><th>{{ __('Name') }}</th><th>{{ __('System') }}</th><th>{{ __('Serial no.') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Status') }}</th><th>{{ __('Documents') }}</th></tr>
        @foreach($sections[4]['rows'] as $e)
            <tr>
                <td>{{ $e['tag_no'] }}</td><td>{{ $e['name'] }}</td><td>{{ $e['system'] ?? '—' }}</td><td>{!! $e['serial_no'] ? e($e['serial_no']) : '<span class="gap">—</span>' !!}</td>
                <td>{{ $e['supplier'] ?? '—' }}@if($e['owner_supplied']) ({{ __('owner') }})@endif</td><td>{{ $e['status'] }}</td><td>{{ count($e['attachments']) }}</td>
            </tr>
        @endforeach
    </table>

    {{-- 6 --}}
    <h2 class="page-break">{{ __($sections[5]['title']) }}</h2>
    <h3>{{ __('Tests') }}</h3>
    <table>
        <tr><th>{{ __('Test') }}</th><th>{{ __('System') }}</th><th>{{ __('Procedure') }}</th><th>{{ __('Campaign') }}</th><th>{{ __('Result') }}</th><th>{{ __('Finished') }}</th></tr>
        @foreach($sections[5]['rows']['tests'] as $t)
            <tr><td>{{ $t['test_no'] }}</td><td>{{ $t['system'] }}</td><td>{{ $t['procedure'] }} · {{ $t['title'] }}</td><td>{{ $t['campaign'] ?? '—' }}</td><td>{{ $t['status'] }}@if($t['superseded']) <span class="muted">({{ __('retested') }})</span>@endif</td><td>{{ $t['finished_at'] ?? '—' }}</td></tr>
        @endforeach
    </table>
    <h3>{{ __('System completion certificates') }}</h3>
    <table>
        <tr><th>{{ __('System') }}</th><th>{{ __('Stage') }}</th><th>{{ __('Yard') }}</th><th>{{ __('Owner') }}</th></tr>
        @foreach($sections[5]['rows']['completions'] as $c)
            <tr>
                <td>{{ $c['system'] }}</td><td>{{ __(\App\Shipbuilding\Services\CompletionService::stageLabel($c['stage'])) }}</td>
                <td>{{ $c['yard'] ?? '—' }} {{ $c['yard_at'] }}</td><td>@if($c['owner_at']){{ $c['owner'] }} {{ $c['owner_at'] }}@if($c['on_behalf']) ({{ __('paper signature') }})@endif @else <span class="gap">{{ __('not signed') }}</span>@endif</td>
            </tr>
        @endforeach
    </table>

    {{-- 7 --}}
    <h2>{{ __($sections[6]['title']) }}</h2>
    <table>
        <tr><th>{{ __('No.') }}</th><th>{{ __('Cat.') }}</th><th>{{ __('Description') }}</th><th>{{ __('System') }}</th><th>{{ __('Status') }}</th><th>{{ __('Owner agreed') }}</th></tr>
        @forelse($sections[6]['rows'] as $p)
            <tr><td>{{ $p['punch_no'] }}</td><td>{{ $p['category'] }}</td><td>{{ $p['description'] }}</td><td>{{ $p['system'] ?? '—' }}</td><td>{{ $p['status'] }}</td><td>{{ $p['owner_agreed_at'] ?? '—' }}</td></tr>
        @empty
            <tr><td colspan="6" class="muted">{{ __('No open punch items.') }}</td></tr>
        @endforelse
    </table>
</body>
</html>
