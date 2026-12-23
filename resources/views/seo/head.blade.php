@if ($seo->description !== '')
        <meta name="description" content="{{ $seo->description }}">
@endif
        <meta name="robots" content="{{ $seo->indexable ? 'index, follow, max-image-preview:large' : 'noindex, follow' }}">
@if ($seo->canonical)
        <link rel="canonical" href="{{ $seo->canonical }}">
        <link rel="alternate" hreflang="ka" href="{{ $seo->canonical }}">
        <link rel="alternate" hreflang="x-default" href="{{ $seo->canonical }}">
@endif
        <meta property="og:site_name" content="{{ config('seo.site_name') }}">
        <meta property="og:locale" content="ka_GE">
        <meta property="og:type" content="{{ $seo->ogType }}">
        <meta property="og:title" content="{{ $seo->title }}">
@if ($seo->description !== '')
        <meta property="og:description" content="{{ $seo->description }}">
@endif
@if ($seo->canonical)
        <meta property="og:url" content="{{ $seo->canonical }}">
@endif
@if ($seo->image)
        <meta property="og:image" content="{{ $seo->image }}">
        <meta name="twitter:image" content="{{ $seo->image }}">
@endif
        <meta name="twitter:card" content="{{ $seo->image ? 'summary_large_image' : 'summary' }}">
        <meta name="twitter:title" content="{{ $seo->title }}">
@if ($seo->description !== '')
        <meta name="twitter:description" content="{{ $seo->description }}">
@endif
@foreach ($seo->jsonLd as $data)
        <script type="application/ld+json" data-seo-page>{!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endforeach
