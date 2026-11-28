<table class="plan">
    <tr>@foreach($head as $h)<th>{{ $h }}</th>@endforeach</tr>
    @foreach($rows as $row)
        <tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
    @endforeach
</table>
