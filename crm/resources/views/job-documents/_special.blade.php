{{-- Special-cargo wording for the shipping documents: dangerous goods and reefer. Prints nothing for ordinary cargo. --}}
@if ($job->is_dangerous || $job->is_reefer)
    <table>
        @if ($job->is_dangerous)
            <tr><th style="width: 22%;">DANGEROUS GOODS</th><td colspan="3"><strong>IMO class {{ $job->imo_class ?: '____' }} &middot; {{ $job->un_number ?: 'UN ____' }}</strong> &mdash; to be handled, stowed and declared under the applicable dangerous-goods regulations.</td></tr>
        @endif
        @if ($job->is_reefer)
            <tr><th style="width: 22%;">REFRIGERATED CARGO</th><td colspan="3"><strong>Carry at {{ $job->reefer_temp_c !== null ? ($job->reefer_temp_c > 0 ? '+' : '') . rtrim(rtrim(number_format((float) $job->reefer_temp_c, 1), '0'), '.') : '____' }} &deg;C</strong> &mdash; keep the temperature continuously; power to be supplied throughout.</td></tr>
        @endif
    </table>
@endif
