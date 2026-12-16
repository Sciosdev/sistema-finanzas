{{-- Usa la misma serie que ApexCharts, incluso si la biblioteca no está disponible. --}}
@if (! empty($chart['series']) || count($chart['rows'] ?? []))
    {{-- En móvil ambas versiones del gráfico de dona ocultan su leyenda. --}}
    @if (! empty($donut))
        <ul class="report-legend" aria-label="{{ $title }}" hidden>
            @foreach ($chart['rows'] as $row)
                @if ($row['amount'] > 0)
                    <li><span style="background-color: {{ preg_match('/^#[0-9a-f]{6}$/iD', $row['color'] ?? '') ? $row['color'] : '#64748b' }}"></span>{{ $row['name'] }}</li>
                @endif
            @endforeach
        </ul>
    @endif
    <details class="report-extra report-values" hidden>
        <summary>Ver importes<span class="visually-hidden"> de {{ $title }}</span></summary>
        @if (isset($chart['series']))
            <div class="table-responsive" tabindex="0" role="region" aria-label="{{ $title }}">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Concepto</th>
                            @foreach ($chart['series'] as $series)
                                <th scope="col" class="text-end">{{ $series['name'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($chart['labels'] as $i => $label)
                            <tr>
                                <th scope="row">{{ $label }}</th>
                                @foreach ($chart['series'] as $series)
                                    <td class="text-end">{{ $money($series['data'][$i]) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <dl class="mb-0">
                @foreach ($chart['rows'] as $item)
                    <div>
                        <dt>{{ $item['name'] }}</dt>
                        <dd>{{ $money($item['amount']) }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </details>
@endif
