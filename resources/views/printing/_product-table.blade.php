@php
    $pairs = [];
    foreach ($fields as $label => $value) { $pairs[] = [$label, $value]; }
    while (count($pairs) % 3 !== 0) { $pairs[] = ['', '']; }
@endphp
<table class="grid">
    <tr><th colspan="3" class="head">{{ $title }}</th></tr>
    @foreach(array_chunk($pairs, 3) as $row)
        <tr>@foreach($row as [$label])<th style="width:33.33%">{{ $label }}</th>@endforeach</tr>
        <tr>@foreach($row as [, $value])<td>{{ $value }}</td>@endforeach</tr>
    @endforeach
</table>
