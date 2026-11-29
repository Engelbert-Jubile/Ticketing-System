@if($filters)
    <table role="presentation" class="filters">
        @foreach(array_chunk($filters, 3, true) as $row)
            <tr>
                @foreach($row as $label => $value)
                    <td colspan="{{ $loop->last ? 4 - count($row) : 1 }}">
                        <div class="label">{{ $label }}</div>
                        {{ $value }}
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>
@endif
