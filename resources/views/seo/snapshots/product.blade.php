<main class="container-shell py-10">
    @include('seo.snapshots.crumbs', ['crumbs' => $crumbs])
    <article class="mt-6">
        @if ($image = $product->imageList()[0] ?? null)
            <img src="{{ $image }}" alt="{{ $name }}" width="600" height="600" fetchpriority="high">
        @endif
        <h1 class="section-title">{{ $name }}</h1>
        <p>
            @if ($brand)ბრენდი: <a href="{{ $brand['url'] }}">{{ $brand['name'] }}</a> · @endif
            კოდი: {{ $product->product_code }}
            @if ($category) · კატეგორია: <a href="{{ $category['url'] }}">{{ $category['name'] }}</a>@endif
        </p>
        <p class="font-bold">{{ $price }}</p>
        <p>{{ $product->in_stock ? 'მარაგშია' : 'არ არის მარაგში' }}</p>
        @if ($summary !== '')<p>{{ $summary }}</p>@endif
        @if ($description !== '')
            <section>
                <h2>აღწერა</h2>
                <div>{!! $description !!}</div>
            </section>
        @endif
        @if ($specs)
            <section>
                <h2>მახასიათებლები</h2>
                <table>
                    <tbody>
                        @foreach ($specs as $row)
                            <tr><th scope="row">{{ $row['label'] }}</th><td>{{ $row['value'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif
        @foreach (array_slice($product->imageList(), 1, 4) as $i => $more)
            @if (is_string($more))<img src="{{ $more }}" alt="{{ $name }} — ფოტო {{ $i + 2 }}" loading="lazy" decoding="async" width="300" height="300">@endif
        @endforeach
    </article>
</main>
