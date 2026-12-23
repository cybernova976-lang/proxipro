@php
    $page = \App\Support\ToolCatalog::SHARE_PAGES[$tool];
    $title = $page['share_title'];
    $imagePath = 'images/outils/partage/'.$tool.'.jpg';
    $image = asset($imagePath).'?v='.filemtime(public_path($imagePath));
    $imageAlt = $page['card_title'].' | Prokejem Outils';
@endphp
<meta property="og:url" content="{{ \App\Support\ToolCatalog::shareUrl($tool) }}">
<meta property="og:type" content="{{ in_array($tool, ['e-invoicing', 'mayotte-invoicing'], true) ? 'article' : 'website' }}">
<meta property="og:locale" content="fr_FR">
<meta property="og:site_name" content="Prokejem Outils">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $page['share_preview'] }}">
<meta property="og:image" content="{{ $image }}">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ $imageAlt }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $page['share_preview'] }}">
<meta name="twitter:image" content="{{ $image }}">
<meta name="twitter:image:alt" content="{{ $imageAlt }}">
<link rel="stylesheet" href="{{ asset('css/tool-share.css') }}?v={{ filemtime(public_path('css/tool-share.css')) }}">
<script defer src="{{ asset('js/tool-share.js') }}?v={{ filemtime(public_path('js/tool-share.js')) }}"></script>
