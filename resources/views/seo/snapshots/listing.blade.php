<main class="container-shell py-10">
    @include('seo.snapshots.crumbs', ['crumbs' => $crumbs])
    <h1 class="section-title mt-4">{{ $heading }}</h1>
    @if ($intro !== '')<p class="mt-3 max-w-2xl text-sm text-muted">{{ $intro }}</p>@endif
    @include('seo.snapshots.category-links', ['categories' => $categories])
    @if (! empty($brands))
        <h2 class="mt-6 font-bold">ბრენდები</h2>
        @include('seo.snapshots.category-links', ['categories' => $brands])
    @endif
    @include('seo.snapshots.product-list', ['products' => $products])
</main>
