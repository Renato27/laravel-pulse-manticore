<x-pulse::card :cols="$cols ?? 4" :rows="$rows ?? 2" :class="$class ?? ''" wire:poll.5s="">
    <x-pulse::card-header name="Manticore Search">
        <x-slot:icon>
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
            </svg>
        </x-slot:icon>
        <x-slot:actions>
            @if(!empty($snapshot))
                <span class="flex items-center gap-1.5 text-xs font-medium">
                    @if($snapshot['connected'] ?? false)
                        <span class="inline-block w-2 h-2 rounded-full bg-green-500"></span>
                        <span class="text-gray-500 dark:text-gray-400">Connected</span>
                    @else
                        <span class="inline-block w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>
                        <span class="text-red-500">Disconnected</span>
                    @endif
                </span>
            @endif
        </x-slot:actions>
    </x-pulse::card-header>

    <x-pulse::scroll :expand="false">

        @if(!empty($snapshot['error']))
            <div class="flex items-center justify-center h-full text-red-500 text-sm p-6">
                {{ $snapshot['error'] }}
            </div>

        @elseif(empty($snapshot))
            <x-pulse::no-results />

        @else

            {{-- Stats row --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-gray-100 dark:divide-gray-800 border-b border-gray-100 dark:border-gray-800">
                @foreach([
                    ['label' => 'QPS',         'value' => number_format($snapshot['qps'] ?? 0, 1),        'unit' => ''],
                    ['label' => 'Avg Latency', 'value' => number_format($snapshot['latency_ms'] ?? 0, 2), 'unit' => 'ms'],
                    ['label' => 'Connections', 'value' => $snapshot['connections'] ?? 0,                   'unit' => ''],
                    ['label' => 'Uptime',      'value' => floor(($snapshot['uptime'] ?? 0) / 3600).'h '.floor((($snapshot['uptime'] ?? 0) % 3600) / 60).'m', 'unit' => ''],
                ] as $stat)
                <div class="p-3">
                    <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">{{ $stat['label'] }}</div>
                    <div class="text-xl font-semibold">
                        {{ $stat['value'] }}
                        @if($stat['unit'])
                            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $stat['unit'] }}</span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>

            {{-- Memory --}}
            @if(($snapshot['memory_mb'] ?? 0) > 0)
            <div class="flex justify-between items-center px-3 py-2 text-xs border-b border-gray-100 dark:border-gray-800">
                <span class="text-gray-500 dark:text-gray-400 uppercase tracking-wide">Memory used</span>
                <span class="font-medium">{{ number_format($snapshot['memory_mb'], 1) }} MB</span>
            </div>
            @endif

            {{-- Command breakdown --}}
            @if(!empty($snapshot['commands']))
            <div class="px-3 py-2 border-b border-gray-100 dark:border-gray-800">
                <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">Total commands</div>
                <div class="grid grid-cols-4 gap-2 text-xs">
                    @foreach(['searches' => 'Searches', 'inserts' => 'Inserts', 'updates' => 'Updates', 'deletes' => 'Deletes'] as $key => $label)
                    <div>
                        <div class="text-gray-500 dark:text-gray-400">{{ $label }}</div>
                        <div class="font-medium">{{ number_format($snapshot['commands'][$key] ?? 0) }}</div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Tables --}}
            @if(!empty($snapshot['tables']))
            <div class="px-3 py-2">
                <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-2">
                    Tables ({{ count($snapshot['tables']) }})
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="text-gray-500 dark:text-gray-400 border-b border-gray-100 dark:border-gray-800">
                                <th class="text-left py-1.5 pr-3 font-medium whitespace-nowrap">Name</th>
                                <th class="text-right py-1.5 px-2 font-medium whitespace-nowrap">Type</th>
                                <th class="text-right py-1.5 px-2 font-medium whitespace-nowrap">Searches</th>
                                <th class="text-right py-1.5 px-2 font-medium whitespace-nowrap">QPM</th>
                                <th class="text-right py-1.5 px-2 font-medium whitespace-nowrap">Avg ms</th>
                                <th class="text-right py-1.5 px-2 font-medium whitespace-nowrap">p95 ms</th>
                                <th class="text-right py-1.5 pl-2 font-medium whitespace-nowrap">p99 ms</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach($snapshot['tables'] as $table)
                            <tr>
                                <td class="py-1.5 pr-3 font-mono">{{ $table['name'] }}</td>
                                <td class="py-1.5 px-2 text-right">
                                    <span class="px-1.5 py-0.5 rounded text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-gray-800">
                                        {{ $table['type'] }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-2 text-right">
                                    {{ number_format($table['searches'] ?? 0) }}
                                </td>
                                <td class="py-1.5 px-2 text-right">
                                    {{ $table['qpm']['queries'] ?? 0 }}
                                </td>
                                <td class="py-1.5 px-2 text-right">
                                    @php $avg = $table['latency_avg_ms'] ?? 0; @endphp
                                    <span @class([
                                        'text-green-600 dark:text-green-400' => $avg < 100,
                                        'text-yellow-600 dark:text-yellow-400' => $avg >= 100 && $avg < 500,
                                        'text-red-600 dark:text-red-400' => $avg >= 500,
                                    ])>{{ $avg }}</span>
                                </td>
                                <td class="py-1.5 px-2 text-right">
                                    @php $p95 = $table['latency_p95_ms'] ?? 0; @endphp
                                    <span @class([
                                        'text-green-600 dark:text-green-400' => $p95 < 100,
                                        'text-yellow-600 dark:text-yellow-400' => $p95 >= 100 && $p95 < 500,
                                        'text-red-600 dark:text-red-400' => $p95 >= 500,
                                    ])>{{ $p95 }}</span>
                                </td>
                                <td class="py-1.5 pl-2 text-right">
                                    @php $p99 = $table['latency_p99_ms'] ?? 0; @endphp
                                    <span @class([
                                        'text-green-600 dark:text-green-400' => $p99 < 100,
                                        'text-yellow-600 dark:text-yellow-400' => $p99 >= 100 && $p99 < 500,
                                        'text-red-600 dark:text-red-400' => $p99 >= 500,
                                    ])>{{ $p99 }}</span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif

        @endif

    </x-pulse::scroll>
</x-pulse::card>