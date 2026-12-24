<x-card title="Statement">
    <x-slot:actions>
        <x-button href="{{ $exportUrl }}" variant="secondary">Export CSV</x-button>
    </x-slot:actions>

    <x-table>
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Date</th>
                <th class="px-4 py-3">Type</th>
                <th class="px-4 py-3">Number</th>
                <th class="px-4 py-3">Debit</th>
                <th class="px-4 py-3">Credit</th>
                <th class="px-4 py-3">Balance</th>
            </tr>
        </x-slot:head>

        @forelse ($statement as $row)
            <tr>
                <td class="px-4 py-3">{{ $row['date'] }}</td>
                <td class="px-4 py-3">{{ $row['type'] }}</td>
                <td class="px-4 py-3 font-medium text-slate-900">
                    @if ($row['url'])
                        <a href="{{ $row['url'] }}" class="text-teal-700 hover:underline">{{ $row['number'] }}</a>
                    @else
                        {{ $row['number'] }}
                    @endif
                </td>
                <td class="px-4 py-3"><x-money :paise="$row['debit_paise']" /></td>
                <td class="px-4 py-3"><x-money :paise="$row['credit_paise']" /></td>
                <td class="px-4 py-3"><x-money :paise="$row['balance_paise']" /></td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="px-4 py-6 text-center text-slate-500">No statement entries yet.</td>
            </tr>
        @endforelse
    </x-table>
</x-card>
