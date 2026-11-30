{{-- Where every live job is in its life, one step per status; a fat step is a backlog --}}
@if ($pipeline)
    <div class="card mb-3">
        <div class="card-header">
            <h2>Job pipeline</h2>
            <span class="text-muted-2" style="font-size: .76rem;">Jobs by stage &mdash; select a stage to see them</span>
        </div>
        <div class="card-body">
            <div class="pipeline">
                @foreach ($pipeline as $step)
                    <a href="{{ $step['href'] }}" class="pipeline__step pipeline__step--{{ $step['tone'] }} {{ $step['count'] ? '' : 'is-empty' }}">
                        <span class="pipeline__count num">{{ $step['count'] }}</span>
                        <span class="pipeline__label">{{ $step['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endif
