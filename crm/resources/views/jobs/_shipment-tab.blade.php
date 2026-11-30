{{-- The Shipment tab (variables from jobs.show, flags in $shipment): the panels a mode and direction need, in the order the
     work happens: carrier booking, export stages, the bill of lading, container detention, import clearance and duty,
     cargo insurance, the licence, and the export proceeds. A panel that does not apply to the job is left out. --}}
@if ($shipment['booking'])
    @include('jobs._sea-booking')
@endif

@if ($shipment['stages'])
    @include('jobs._export-stages')
@endif

@if ($shipment['bl'])
    @include('jobs._bl-release')
@endif

@if ($shipment['detention'])
    @include('jobs._container-detention')
@endif

@if ($shipment['clearance'])
    @include('jobs._import-clearance')
    @include('jobs._duty-estimate')
@endif

@if ($shipment['insurance'])
    @include('jobs._insurance')
@endif

@if ($shipment['licence'])
    @include('jobs._licence')
@endif

@if ($shipment['realisation'])
    @include('jobs._export-realisation')
@endif
