<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 27rem), 1fr)); gap: 1rem; align-items: start">
    <details class="inventory-panel" open>
        <summary><strong>Summary</strong></summary>
        <dl>
            @foreach ($metrics as $label => $value)
                <dt>{{ $label }}</dt>
                <dd>{{ number_format($value, 0, ',', '.') }}</dd>
            @endforeach
        </dl>
    </details>
    <details class="inventory-panel" open>
        <summary><strong>Sales and expenses</strong></summary>
        @php($maximum = max(1, max(array_column($trend, 'sales')), max(array_column($trend, 'expenses'))))
        <div class="inventory-table-wrap">
            <table class="inventory-table">
                <thead><tr><th scope="col">Period</th><th scope="col">Sales (IDR)</th><th scope="col">Expenses (IDR)</th></tr></thead>
                <tbody>
                    @foreach ($trend as $period)
                        <tr>
                            <th scope="row">{{ $period['label'] }}</th>
                            @foreach (['sales' => 'Sales', 'expenses' => 'Expenses'] as $key => $label)
                                <td>
                                    <meter style="display: block; width: 100%" min="0" max="{{ $maximum }}"
                                        value="{{ $period[$key] }}" aria-label="{{ $label }} for {{ $period['label'] }}"></meter>
                                    {{ number_format($period[$key], 0, ',', '.') }}
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</div>
