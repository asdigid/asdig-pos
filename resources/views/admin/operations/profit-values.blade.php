<td>{{ $money($row['revenue']) }}</td>
<td>{{ $money($row['covered_revenue']) }}</td>
<td>{{ $row['costed_lines'] > 0 ? $money($row['cost']) : '—' }}</td>
<td>{{ $row['costed_lines'] > 0 ? $money($profit($row)) : '—' }}</td>
<td>{{ $margin($row) }}</td>
<td>{{ number_format($row['uncosted_lines']) }}</td>
