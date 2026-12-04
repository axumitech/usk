@php
    $context = $result->run->context;
    $logoPath = base_path('public/assets/usk/logo.png');
    $usk = str_contains(\Illuminate\Support\Str::lower($context['university']), 'simon kimbangu');
    $logo = $usk && is_readable($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null;
    $labels = ['passed' => 'Validé', 'recognized' => 'Reconnu', 'compensated' => 'Compensé', 'failed' => 'Non validé', 'incomplete' => 'Incomplet', 'eliminatory' => 'Éliminatoire'];
    $amount = static fn ($value, $divisor = 100, $precision = 2) => $value === null ? '—' : rtrim(rtrim(number_format($value / $divisor, $precision, ',', ' '), '0'), ',');
    $grade = static fn ($value) => $value === null ? '—' : str_replace('.', ',', $value);
    $retakes = static fn ($units) => $units->whereIn('status', ['failed', 'eliminatory'])->count();
    $unitGroups = collect($periods)->map(fn ($group) => collect($group['edition']->snapshot['units'])->whereInStrict('id', $group['period']['units']));
@endphp
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
@page { margin: 31pt 36pt 40pt; }
body { font-family: DejaVu Sans, sans-serif; color: #162436; font-size: 8pt; }
h1 { font-size: 15pt; margin: 7pt 0 2pt; }
p { margin: 2pt 0; }
.meta { color: #43546a; }
.small { font-size: 7pt; }
.masthead { width: 100%; border-bottom: 2pt solid #203752; text-align: center; margin-bottom: 8pt; }
.masthead td { vertical-align: middle; padding: 0 0 7pt; }
.masthead .mark { width: 60pt; }
.masthead img { width: 43pt; height: 43pt; }
.university { font-size: 12pt; font-weight: bold; }
.identity { font-size: 9pt; padding: 5pt 8pt; margin: 7pt 0 5pt; border: 0.5pt solid #ced6e0; background: #f6f8fa; }
.identity strong { font-size: 10pt; }
.result-table { width: 100%; border-collapse: collapse; margin: 9pt 0 4pt; }
.result-table thead { display: table-header-group; }
.result-table th, .result-table td { border: 0.5pt solid #c7d1dc; padding: 3pt 4pt; overflow-wrap: anywhere; }
.result-table th { background: #f1f4f7; }
.result-table .heading { background: #e1e8ef; color: #203752; padding: 5pt 4pt; text-transform: uppercase; letter-spacing: 0.35pt; }
.result-table .numeric { text-align: center; white-space: nowrap; }
.result-table .unit td { background: #f7f9fb; font-weight: bold; }
.result-table .component .subject { padding-left: 10pt; }
.result-table .muted { color: #56677b; }
.result-table .passed, .result-table .recognized { color: #21653f; }
.result-table .compensated { color: #7a5316; }
.result-table .failed, .result-table .eliminatory { color: #914244; }
.result-table .number-col { width: 7%; }
.result-table .left { text-align: left; }
.result-table .period-title { font-size: 10pt; }
.result-table tr { page-break-inside: avoid; }
.summary { margin: 6pt 0 4pt; text-align: center; page-break-inside: avoid; }
.summary .metric { width: 25%; }
.summary td { font-weight: bold; font-size: 9pt; }
.summary th { font-weight: normal; }
.summary .heading { font-weight: bold; }
.annual { margin-top: 10pt; }
.summary.with-decision .metric { width: 17%; }
.summary .decision { width: 32%; }
.source { margin: 5pt 0 10pt; page-break-inside: avoid; }
.verification { color: #43546a; overflow-wrap: anywhere; }
</style>
</head>
<body>
<table class="masthead">
    <tr>
        @if($logo || !empty($qr))
            <td class="mark">@if($logo)<img src="{{ $logo }}" alt="Université Simon Kimbangu">@endif</td>
        @endif
        <td>
            <div class="university">{{ $context['university'] }}</div>
            <p>{{ $context['faculty'] }}</p>
            <p>{{ $context['program'] }} · {{ $context['level'] }} · Année académique {{ $context['year'] }}</p>
            <h1>{{ $title }}</h1>
            @if(!$showSource)<p class="meta">Session {{ $context['session'] }} · Édition {{ $result->run->edition }}</p>@endif
        </td>
        @if($logo || !empty($qr))
            <td class="mark">
                @if(!empty($qr))
                    <a href="{{ $verificationUrl }}"><img src="{{ $qr }}" alt="QR de vérification"></a>
                @endif
            </td>
        @endif
    </tr>
</table>
<div class="identity">Étudiant <strong>{{ $result->snapshot['student'] }}</strong> · Matricule {{ $result->snapshot['matricule'] ?: '—' }}</div>
@if($showSource)
    <p class="meta small">Récapitulatif des résultats publiés
        @if($sharedSource) · Session {{ $context['session'] }} · Édition {{ $result->run->edition }} · Publication du {{ $result->run->published_at->copy()->timezone('Africa/Kinshasa')->format('d/m/Y') }}@endif
    </p>
    @if($sharedSource)<p class="meta small">Référence du résultat {{ $result->reference }}</p>@endif
    @if(!empty($qr))<p class="meta small">Référence {{ $reference }} · Vérifier le document · <a class="verification" href="{{ $verificationUrl }}">{{ $verificationUrl }}</a></p>@endif
@else
    <p class="meta small">Référence {{ $reference }} · Maquette {{ $context['curriculum'] }} · Règlement {{ $context['regulation_version'] }} · {{ $context['regulation'] }}</p>
    @if($result->run->approved_at)<p class="meta small">Approuvé le {{ $result->run->approved_at->copy()->timezone('Africa/Kinshasa')->format('d/m/Y H:i') }}</p>@endif
    @if(!empty($qr))<p class="meta small">Vérifier le document · <a class="verification" href="{{ $verificationUrl }}">{{ $verificationUrl }}</a></p>@endif
@endif
@foreach($periods as $key => $group)
    @php
        $period = $group['period'];
        $edition = $group['edition'];
        $source = $edition->run->context;
        $units = $unitGroups[$key];
        $compensated = $units->where('status', 'compensated');
        $average = $period['grade'] === null ? '—' : $grade($period['grade']).' / '.$amount($source['scale']);
        $decision = isset($source['period_code']) ? $source['decisions'][$edition->decision]['label'] : null;
    @endphp
    @include('results.period-units', ['heading' => $period['name'], 'units' => $units])
    @include('results.report-summary', [
        'heading' => 'Bilan · '.$period['name'], 'planned' => $units->sum('credits'), 'earned' => $units->sum('earned_credits'),
        'retakeCount' => $retakes($units), 'average' => $average, 'decision' => $decision, 'annual' => false,
    ])
    @if($compensated->isNotEmpty())
        @include('results.period-units', ['heading' => 'Unités d’enseignement compensées · '.$period['name'], 'units' => $compensated])
    @endif
    @if($showSource && ! $sharedSource)
        <div class="source meta small">
            <p>Session {{ $source['session'] }} · Édition {{ $edition->run->edition }} · Publication du {{ $edition->run->published_at->copy()->timezone('Africa/Kinshasa')->format('d/m/Y') }}</p>
            <p>Référence du résultat {{ $edition->reference }}</p>
        </div>
    @endif
@endforeach
@if($showAnnual)
    @php
        $allUnits = $unitGroups->collapse();
        $compatibleCredits = collect($periods)->map(fn ($group) => $group['edition']->run->context['credit_label'] ?? 'crédits')->unique()->count() <= 1;
        $annualGrade = $annualResult?->snapshot['annual'] ?? null;
    @endphp
    @include('results.report-summary', [
        'heading' => 'Résultats de l’année', 'planned' => $annualResult?->snapshot['credits']['planned'] ?? ($compatibleCredits ? $allUnits->sum('credits') : null),
        'earned' => $annualResult?->snapshot['credits']['earned'] ?? ($compatibleCredits ? $allUnits->sum('earned_credits') : null),
        'retakeCount' => $retakes($allUnits), 'average' => $annualGrade === null ? '—' : $grade($annualGrade).' / '.$amount($context['scale']),
        'decision' => $annualResult ? $context['decisions'][$annualResult->decision]['label'] : '—', 'annual' => true,
    ])
@endif
</body>
</html>
