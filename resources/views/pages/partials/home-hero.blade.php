@php
    $homeTiles = $situationTiles ?? [];
    $homeTileFallback = [];
    if (count($homeTiles) < 4) {
        foreach (array_slice(array_keys(\App\Support\MarketplaceCategoryRegistry::enabledServices()), 0, 7) as $homeUniverse) {
            $homeTileFallback[] = ['label' => $homeUniverse, 'url' => route('demand.create', ['category' => $homeUniverse])];
        }
    }
@endphp
<header class="ph-hero" id="home-hero">
    <picture class="ph-hero__photo" aria-hidden="true">
        <source media="(max-width: 1024px)" srcset="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7">
        <img src="{{ asset('images/home/artisan-maison-panorama-1920.webp') }}" srcset="{{ asset('images/home/artisan-maison-panorama-960.webp') }} 960w, {{ asset('images/home/artisan-maison-panorama-1920.webp') }} 1920w" sizes="54vw" width="1920" height="960" alt="" fetchpriority="high" decoding="async">
    </picture>
    <div class="ph-wrap">
        <div class="ph-hero__col">
            <p class="ph-chip"><i></i>Services du quotidien<span class="ph-chip__more">· Particuliers et professionnels</span></p>
            <h1 class="ph-hero__title">Décrivez votre problème, <span>recevez des propositions.</span></h1>
            <p class="ph-lead">Touchez ce qui vous arrive. Les prestataires concernés vous répondent, et c’est vous qui choisissez.</p>

            <section class="ph-picker" id="home-search" aria-labelledby="home-picker-title">
                <h2 id="home-picker-title">Quel est votre problème ?</h2>
                <p class="ph-picker__sub">Quelques questions simples, et votre demande s’écrit toute seule.</p>
                <ul class="ph-tiles">
                    @foreach($homeTiles as $homeTile)
                        <li><a class="ph-tile" href="{{ $homeTile['url'] }}"><img src="{{ $homeTile['picto_url'] }}" alt="" width="38" height="38"><span>{{ $homeTile['label'] }}</span></a></li>
                    @endforeach
                    @foreach($homeTileFallback as $homeUniverse)
                        <li><a class="ph-tile" href="{{ $homeUniverse['url'] }}"><img src="{{ asset('img/pk-situations/autre-besoin.svg') }}" alt="" width="38" height="38"><span>{{ $homeUniverse['label'] }}</span></a></li>
                    @endforeach
                    <li><a class="ph-tile ph-tile--other" href="{{ route('demand.create') }}"><img src="{{ asset('img/pk-situations/autre-besoin.svg') }}" alt="" width="38" height="38"><span>Autre besoin</span></a></li>
                </ul>
                {{-- Le texte tapé n'a pas d'attribut name : il ne part jamais dans une adresse. --}}
                <form class="ph-ask" id="pkSearchForm" role="search" action="{{ route('demand.create') }}" method="GET">
                    <div class="ph-field">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input id="pkSearchField" type="search" aria-label="Décrivez votre besoin en quelques mots" placeholder="Ou écrivez : fuite, ménage…" autocomplete="off" maxlength="80" role="combobox" aria-expanded="false" aria-controls="pkSearchSuggest" aria-autocomplete="list">
                        <ul class="ph-suggest" id="pkSearchSuggest" role="listbox" hidden></ul>
                    </div>
                    <button type="submit" class="ph-btn">Décrire mon besoin <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                </form>
                <p class="ph-free"><b>Publier un besoin est gratuit.</b> Vous ne payez que la prestation que vous acceptez.</p>
                <script type="application/json" id="pkSearchConfig">{!! Illuminate\Support\Js::encode($searchConfig ?? []) !!}</script>
            </section>
        </div>
    </div>
</header>
