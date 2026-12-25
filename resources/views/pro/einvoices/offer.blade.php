@php
    $fxOffers ??= \App\Services\EInvoicing\PartnerCommerce::offers(\App\Services\EInvoicing\PartnerCommerce::rules());
    $fxOffer = $fxOffers[$fxKey] ?? null;
@endphp
<div style="margin:12px 0;padding:12px 14px;border-radius:12px;background:#eef4ff;color:#203763;font-size:14px;line-height:1.55;text-align:left">
    <strong>Facturation électronique</strong><br>
    @if(empty($fxOffer['included']))
        Échanges via SUPER PDP non inclus. Acheter cette formule ne débloque ni l’envoi ni la réception.
    @else
        Inclus après vérification de l’entreprise et autorisation par sens. Envoi sur confirmation et relève automatique en option, selon les droits et plafonds accordés.
        @if(!config('einvoicing.partner.send')) Envoi fermé. @endif
        @if(!config('einvoicing.partner.receive')) Réception fermée. @endif
        Alerte à {{ $fxOffer['threshold'] }} documents par mois, sans supplément automatique.
        À la fin de l’accès, les échanges s’arrêtent et les copies enregistrées restent consultables.
        @if(request()->routeIs('pro.subscription'))
            <a href="{{ route('pro.einvoices.partner.index') }}">Vérifier mes accès à SUPER PDP →</a>
        @endif
    @endif
</div>
