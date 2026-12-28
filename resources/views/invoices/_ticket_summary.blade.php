{{-- Suivi du ticket modérateur : bloc facultatif du modèle. $rows : totaux par entreprise, $total : total général. --}}
@php $ticketMoney = fn ($value) => number_format((float) $value, 0, ',', ' '); @endphp
<section style="margin-top: 12px; border: 1px solid #94a3b8;">
    <div class="box-title">{{ $template->label('ticket_title') }}</div>
    <table class="ticket-summary">
        <thead>
            <tr>
                <th>{{ $template->label('col_service') }}</th>
                <th class="right">{{ $template->label('ticket_due') }}</th>
                <th class="right">{{ $template->label('ticket_paid') }}</th>
                <th class="right">{{ $template->label('ticket_remaining') }}</th>
                <th class="right">{{ $template->label('ticket_count') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ([...$rows, ['name' => 'Total général — '.$total['count'].' '.$template->label('unit'), 'totals' => $total]] as $line)
                <tr>
                    <td>{{ $line['name'] }}</td>
                    <td class="right">{{ $ticketMoney($line['totals']['ticket_due']) }}</td>
                    <td class="right">{{ $ticketMoney($line['totals']['ticket_paid']) }}</td>
                    <td class="right">{{ $ticketMoney($line['totals']['ticket_remaining']) }}</td>
                    <td class="right">{{ $line['totals']['ticket_paid_count'] }} / {{ $line['totals']['ticket_partial_count'] }} / {{ $line['totals']['ticket_unpaid_count'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
<style>
    .ticket-summary td, .ticket-summary th { padding: 5px 8px; border-bottom: 1px solid #cbd5e1; font-size: 9px; text-align: left; }
    .ticket-summary th { color: #14532d; background: #f1f5f9; text-transform: uppercase; letter-spacing: .3px; }
    .ticket-summary .right { text-align: right; font-weight: bold; }
    .ticket-summary tr:last-child td { border-bottom: 0; }
</style>
