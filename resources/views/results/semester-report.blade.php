@php
    $result = $semesters[2]['edition'];
    $sharedSource = $result->is($semesters[1]['edition']);
    $sameAnnualEdition = $sharedSource && ! isset($result->run->context['period_code'])
        && count($result->snapshot['periods']) === count($semesters);
@endphp
@include('results.student-report', [
    'title' => 'Résultats des deux semestres', 'periods' => $semesters, 'showSource' => true, 'sharedSource' => $sharedSource,
    'showAnnual' => true, 'annualResult' => $sameAnnualEdition ? $result : null,
])
