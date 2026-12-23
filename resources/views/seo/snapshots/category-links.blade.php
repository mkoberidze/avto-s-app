@if ($categories)
    <ul class="mt-4 flex flex-wrap gap-3">
        @foreach ($categories as $link)
            <li><a href="{{ $link['url'] }}">{{ $link['name'] }}</a></li>
        @endforeach
    </ul>
@endif
