<main class="container-shell py-10">
    @include('seo.snapshots.crumbs', ['crumbs' => $crumbs])
    <article class="mt-6">
        @if ($image = $product->imageList()[0] ?? null)
            <img src="{{ $image }}" alt="{{ $product->name_ka }}" width="600" height="600" fetchpriority="high">
        @endif
        <h1 class="section-title">{{ $product->name_ka }}</h1>
        <p>@if ($product->brand){{ $product->brand }} · @endif კოდი: {{ $product->product_code }}</p>
        <p class="font-bold">{{ $price }}</p>
        <p>{{ $product->in_stock ? 'მარაგშია' : 'არ არის მარაგში' }}</p>
        @if ($summary !== '')<p>{{ $summary }}</p>@endif
        @if ($description !== '')<div>{!! $description !!}</div>@endif
    </article>
</main>
