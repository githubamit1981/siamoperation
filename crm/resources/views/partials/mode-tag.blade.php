{{-- The job's type as a coloured tag, e.g. "Road Export": orange road, blue sea, purple air, green rail. --}}
<span class="mode-tag mode-tag--{{ $job->operation_type }} {{ $class ?? '' }}">{{ ucfirst($job->operation_type) }}{{ ($withDirection ?? true) ? ' ' . ucfirst($job->shipment_type) : '' }}</span>
