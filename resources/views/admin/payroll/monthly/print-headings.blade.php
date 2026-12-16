<colgroup>
    @foreach($printColumns as $column)
        <col style="width: {{ number_format($column['width'] / $totalWidth * 100, 4, '.', '') }}%">
        @if($column['second'])
            <col style="width: {{ number_format($column['second'] / $totalWidth * 100, 4, '.', '') }}%">
        @endif
    @endforeach
</colgroup>
<thead>
    <tr>@foreach($printColumns as $column)<th scope="col"{!! $column['second'] ? ' colspan="2"' : '' !!}>{{ $column['label'] }}</th>@endforeach</tr>
</thead>
