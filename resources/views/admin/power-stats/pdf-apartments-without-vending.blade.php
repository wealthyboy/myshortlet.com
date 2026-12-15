<h2>Apartments that did not vend electricity</h2>
@foreach($monthsWithoutVending as $month)
    @php($count = count($month['apartments']))
    <div class="report-section">
        <h3>{{ $month['label'] }}</h3>
        <p>{{ \App\Support\AdminDate::range($month['start'], $month['end']) }} ·
            @if($count)
                {{ $count }} {{ \Illuminate\Support\Str::plural('apartment', $count) }} with no vending or estimated billing
            @else
                All apartments vended electricity or had estimated billing
            @endif
        </p>
        @if($count)
            <table style="table-layout:fixed" aria-label="Apartments with no vending or estimated billing in {{ $month['label'] }}">
                <tbody>
                    @foreach(array_chunk($month['apartments'], 3) as $row)
                        <tr>
                            @foreach(array_pad($row, 3, null) as $apartment)
                                <td>
                                    @if($apartment)
                                        <strong>{{ $apartment[0] }}</strong> · {{ $apartment[1] }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endforeach
