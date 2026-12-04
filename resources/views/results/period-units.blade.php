<table class="result-table">
    <thead>
        <tr><th class="heading period-title" colspan="8">{{ $heading }}</th></tr>
        <tr>
            <th class="left" style="width:13%" rowspan="2">Code</th>
            <th class="left" style="width:37%" rowspan="2">Intitulé UE / EC</th>
            <th colspan="2">Crédits</th>
            <th colspan="2">Note</th>
            <th style="width:8%" rowspan="2">Coeff.</th>
            <th style="width:14%" rowspan="2">Décision</th>
        </tr>
        <tr><th class="number-col">EC</th><th class="number-col">UE</th><th class="number-col">EC</th><th class="number-col">UE</th></tr>
    </thead>
    <tbody>
        @foreach($units as $unit)
            <tr class="unit">
                <td>{{ $unit['code'] }}</td>
                <td>{{ $unit['name'] }}</td>
                <td></td>
                <td class="numeric">{{ $amount($unit['credits']) }}</td>
                <td></td>
                <td class="numeric">{{ $grade($unit['grade']) }}</td>
                <td></td>
                <td class="{{ $unit['status'] }}">{{ $labels[$unit['status']] }}</td>
            </tr>
            @foreach($unit['items'] as $item)
                <tr class="component">
                    <td class="muted">{{ $item['code'] }}</td>
                    <td class="subject">{{ $item['name'] }}</td>
                    <td class="numeric">{{ $amount($item['credits']) }}</td>
                    <td></td>
                    <td class="numeric">{{ $grade($item['grade']) }}</td>
                    <td></td>
                    <td class="numeric">{{ $amount($item['coefficient'], 1000, 3) }}</td>
                    <td class="{{ $item['status'] }}">{{ $labels[$item['status']] }}</td>
                </tr>
            @endforeach
        @endforeach
    </tbody>
</table>
