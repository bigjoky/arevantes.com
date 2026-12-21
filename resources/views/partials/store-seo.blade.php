{{--
    Metadatos de la tienda en el HTML inicial (buscadores y vistas previas al
    compartir). Se indexan el catálogo, las fichas y los textos legales; carrito,
    pedido, pago y cuenta no.
--}}
@php
    $storeName = (string) data_get($page, 'props.store.name', config('store.name'));
    $storeProduct = $storeComponent === 'store/product' ? data_get($page, 'props.product') : null;
    $storeQuery = array_filter(['category' => request('category'), 'page' => request('page') > 1 ? request('page') : null]);
    $storeCanonical = url()->current().($storeComponent === 'store/home' && $storeQuery ? '?'.http_build_query($storeQuery) : '');
    $storeIndexable = in_array($storeComponent, ['store/home', 'store/product', 'store/legal'], true) && ! filled(request('q'));
    $storeTitle = match ($storeComponent) {
        'store/product' => $storeProduct['name'] ?? $storeName,
        'store/legal' => (string) data_get($page, 'props.title'),
        'store/home' => 'Catálogo',
        default => null,
    };
    $storeFullTitle = $storeTitle ? $storeTitle.' · '.$storeName : $storeName;
    $storeDescription = $storeProduct
        ? \Illuminate\Support\Str::limit(trim(($storeProduct['brand'] ? $storeProduct['brand'].'. ' : '').($storeProduct['description'] ?: $storeProduct['name'])), 155)
        : ($storeComponent === 'store/home' ? 'Catálogo de '.$storeName.': compra online con envío o recogida en tienda.' : null);
    $storeImage = $storeProduct['image'] ?? null;
    $storeImage = $storeImage && ! str_starts_with($storeImage, 'http') ? url($storeImage) : $storeImage;
    $storeStructuredData = $storeProduct && $storeProduct['price_incl'] !== null ? array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $storeProduct['name'],
        'sku' => $storeProduct['sku'],
        'brand' => $storeProduct['brand'] ? ['@type' => 'Brand', 'name' => $storeProduct['brand']] : null,
        'image' => $storeImage,
        'description' => $storeDescription,
        'offers' => [
            '@type' => 'Offer',
            'url' => $storeCanonical,
            'priceCurrency' => 'EUR',
            'price' => number_format((float) $storeProduct['price_incl'], 2, '.', ''),
            'availability' => ($storeProduct['stock'] ?? 0) > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'seller' => ['@type' => 'Organization', 'name' => $storeName],
        ],
    ]) : null;
@endphp
<title data-inertia="title">{{ $storeFullTitle }}</title>
<meta data-inertia="robots" name="robots" content="{{ $storeIndexable ? 'index, follow' : 'noindex, follow' }}">
@if ($storeIndexable)
    <link data-inertia="canonical" rel="canonical" href="{{ $storeCanonical }}">
@endif
@if ($storeDescription)
    <meta data-inertia="description" name="description" content="{{ $storeDescription }}">
    <meta data-inertia="og-description" property="og:description" content="{{ $storeDescription }}">
@endif
<meta data-inertia="og-type" property="og:type" content="{{ $storeProduct ? 'product' : 'website' }}">
<meta data-inertia="og-locale" property="og:locale" content="es_ES">
<meta data-inertia="og-site-name" property="og:site_name" content="{{ $storeName }}">
<meta data-inertia="og-title" property="og:title" content="{{ $storeFullTitle }}">
<meta data-inertia="og-url" property="og:url" content="{{ $storeCanonical }}">
@if ($storeImage)
    <meta data-inertia="og-image" property="og:image" content="{{ $storeImage }}">
    <meta data-inertia="twitter-card" name="twitter:card" content="summary_large_image">
@endif
@if ($storeStructuredData)
    <script data-inertia="product-structured-data" type="application/ld+json">{!! json_encode($storeStructuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endif
