<table class="result-table summary{{ $annual ? ' annual' : '' }}{{ $decision === null ? '' : ' with-decision' }}">
    <thead>
        <tr><th class="heading" colspan="{{ $decision === null ? 4 : 5 }}">{{ $heading }}</th></tr>
        <tr>
            <th class="metric">Crédits à obtenir</th>
            <th class="metric">Crédits acquis</th>
            <th class="metric">UE à reprendre</th>
            <th class="metric">{{ $annual ? 'Moyenne annuelle' : 'Moyenne' }}</th>
            @if($decision !== null)<th class="decision">Décision du jury</th>@endif
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ $amount($planned) }}</td>
            <td>{{ $amount($earned) }}</td>
            <td>{{ $retakeCount }}</td>
            <td>{{ $average }}</td>
            @if($decision !== null)<td>{{ $decision }}</td>@endif
        </tr>
    </tbody>
</table>
