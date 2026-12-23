<main class="container-shell py-10">
    <h1 class="section-title">{{ config('seo.site_name') }} — უსაფრთხოების სისტემები საქართველოში</h1>
    <p class="mt-3 text-muted">{{ $heading }}</p>
    @include('seo.snapshots.category-links', ['categories' => $categories])
    @include('seo.snapshots.product-list', ['products' => $products])
</main>
