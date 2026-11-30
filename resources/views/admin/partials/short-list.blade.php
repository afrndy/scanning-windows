@php($limit = 3)
@if (empty($items))
    <span class="text-muted">-</span>
@else
    <ul class="diagnosis-list {{ $class ?? '' }}">
        @foreach (array_slice($items, 0, $limit) as $item)
            <li>{{ $item }}</li>
        @endforeach
        @if (count($items) > $limit)
            <li class="text-muted list-unstyled">+{{ count($items) - $limit }} lagi</li>
        @endif
    </ul>
@endif
