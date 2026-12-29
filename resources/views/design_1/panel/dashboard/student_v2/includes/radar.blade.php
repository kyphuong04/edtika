{{-- $scores: ['reading' => 0..10, ...] hoặc null --}}
@php
    $axes = ['reading', 'writing', 'speaking', 'listening', 'vocabulary', 'grammar'];
    $labels = [[160, 34], [265, 90], [265, 191], [160, 252], [53, 191], [53, 90]];
    $point = function ($index, $radius) {
        $angle = deg2rad(-90 + $index * 60);
        return [round(160 + cos($angle) * $radius, 2), round(137 + sin($angle) * $radius, 2)];
    };
    $polygon = function (array $values) use ($point) {
        $points = [];
        foreach ($values as $index => $value) {
            $points[] = implode(',', $point($index, 85 * max(0, min(10, $value)) / 10));
        }
        return implode(' ', $points);
    };
@endphp

<div class="sd-radar {{ empty($scores) ? 'is-empty' : '' }}">
    <svg viewBox="22 14 276 246" role="img" aria-label="{{ trans('student_dashboard.radar_label') }}">
        @foreach([10, 8, 6, 4, 2] as $ring)
            <polygon points="{{ $polygon(array_fill(0, 6, $ring)) }}" fill="{{ $ring === 10 ? '#F9F7FC' : 'none' }}" stroke="{{ $ring === 10 ? '#D2C7DE' : '#E2DBEA' }}" stroke-width=".9"/>
        @endforeach
        @foreach($axes as $index => $axis)
            <line x1="160" y1="137" x2="{{ $point($index, 85)[0] }}" y2="{{ $point($index, 85)[1] }}" stroke="#E2DBEA" stroke-width=".9"/>
        @endforeach

        @if(!empty($scores))
            <polygon points="{{ $polygon(array_map(function ($axis) use ($scores) { return $scores[$axis] ?? 0; }, $axes)) }}" fill="#5A2B81" fill-opacity=".16" stroke="#5A2B81" stroke-width="1.9" stroke-linejoin="round"/>
            @foreach($axes as $index => $axis)
                @php $dot = $point($index, 85 * ($scores[$axis] ?? 0) / 10); @endphp
                <circle cx="{{ $dot[0] }}" cy="{{ $dot[1] }}" r="4.3" fill="#5A2B81" stroke="#fff" stroke-width="1.6"><title>{{ ucfirst($axis) }}: {{ $scores[$axis] ?? 0 }}/10</title></circle>
            @endforeach
        @endif

        @foreach($axes as $index => $axis)
            <text x="{{ $labels[$index][0] }}" y="{{ $labels[$index][1] }}" text-anchor="middle">{{ ucfirst($axis) }}</text>
        @endforeach
    </svg>
    <p>{{ trans('student_dashboard.' . (empty($scores) ? 'radar_empty' : 'radar_note')) }}</p>
</div>
