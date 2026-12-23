<nav aria-label="breadcrumbs" class="text-sm text-muted">
    @foreach ($crumbs as $crumb)
        @if (! $loop->last)<a href="{{ $crumb['url'] }}">{{ $crumb['name'] }}</a> / @else<span>{{ $crumb['name'] }}</span>@endif
    @endforeach
</nav>
