@if ($products)
    <ul class="mt-6 grid grid-cols-2 gap-4 xl:grid-cols-4">
        @foreach ($products as $card)
            <li>
                <a href="{{ $card['url'] }}">
                    @if ($card['image'])<img src="{{ $card['image'] }}" alt="{{ $card['name'] }}" loading="lazy" decoding="async" width="300" height="300">@endif
                    <span class="block font-semibold">{{ $card['name'] }}</span>
                </a>
                <span class="text-sm">{{ $card['price'] }}</span>
            </li>
        @endforeach
    </ul>
@endif
