@php
    $context = $result->run->context;
    $periodScoped = isset($context['period_code']);
    $title = match ($kind) {
        'transcript' => 'Relevé annuel officiel',
        default => $periodScoped ? 'Bulletin de période officiel' : 'Bulletin officiel',
    };
    $periods = array_map(fn ($period) => ['period' => $period, 'edition' => $result], $result->snapshot['periods']);
@endphp
@include('results.student-report', ['periods' => $periods, 'showSource' => false, 'showAnnual' => ! $periodScoped, 'annualResult' => $periodScoped ? null : $result])
