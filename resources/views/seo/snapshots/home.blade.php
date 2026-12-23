<main class="container-shell py-10">
    <h1 class="section-title">{{ config('seo.site_name') }} — უსაფრთხოების სისტემები საქართველოში</h1>
    <p class="mt-3 text-muted">{{ $heading }}</p>
    <h2 class="mt-6 font-bold">კატეგორიები</h2>
    @include('seo.snapshots.category-links', ['categories' => $categories])
    @if (! empty($brands))
        <h2 class="mt-6 font-bold">ბრენდები</h2>
        @include('seo.snapshots.category-links', ['categories' => $brands])
        <p><a href="/brands">ყველა ბრენდი</a></p>
    @endif
    <h2 class="mt-6 font-bold">პროდუქცია</h2>
    @include('seo.snapshots.product-list', ['products' => $products])
</main>
