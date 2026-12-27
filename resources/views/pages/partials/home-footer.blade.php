<footer class="ph-footer" id="home-footer">
    <div class="ph-wrap">
        <div class="ph-footer__grid">
            <div class="ph-footer__brand">
                <x-brand-mark variant="wordmark" :size="36" :decorative="false" />
                <p>{{ \App\Support\SeoStructuredData::IDENTITY }}</p>
                <div class="ph-footer__actions">
                    <button type="button" class="ph-footer__share" data-site-share-trigger><i class="fas fa-share-nodes" aria-hidden="true"></i>Partager {{ config('app.name', 'Prokejem') }}</button>
                    <button type="button" class="ph-footer__share" data-pwa-install-trigger><i class="fas fa-download" aria-hidden="true"></i>Installer l'application</button>
                </div>
                @if(collect(config('site.social', []))->filter()->isNotEmpty())
                <div class="ph-footer__social">
                    @foreach(config('site.social') as $network => $url)
                        @if($url)
                            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ ucfirst($network) }}"><i class="fab fa-{{ $network }}{{ $network === 'linkedin' ? '-in' : ($network === 'facebook' ? '-f' : '') }}" aria-hidden="true"></i></a>
                        @endif
                    @endforeach
                </div>
                @endif
            </div>
            <div>
                <h3>Plateforme</h3>
                <ul>
                    <li><a href="{{ url('/ads') }}">Annonces des membres</a></li>
                    <li><a href="{{ route('providers.index') }}">Consulter l’annuaire</a></li>
                    <li><a href="{{ route('services.index') }}">Services par métier</a></li>
                    <li><a href="{{ route('tools.index') }}">Prokejem Outils</a></li>
                    <li><a href="{{ route('tools.create-invoice') }}">Créer une facture</a></li>
                    <li><a href="{{ route('tools.create-quote') }}">Créer un devis</a></li>
                    <li><a href="{{ route('tools.e-invoicing') }}">Facturation électronique</a></li>
                    <li><a href="{{ route('tools.pdf-form') }}">Remplir un formulaire PDF</a></li>
                    <li><a href="{{ route('tools.pdf-editor') }}">Éditeur PDF</a></li>
                    <li><a href="{{ route('tools.photo-editor') }}">Modifier une photo</a></li>
                    <li><a href="{{ route('tools.convert') }}">Convertir un fichier</a></li>
                    <li><a href="{{ route('tools.compress') }}">Compresser un fichier</a></li>
                    <li><a href="{{ route('guides.index') }}">Conseils pratiques</a></li>
                    <li><a href="{{ route('register') }}">Créer un compte</a></li>
                    <li><a href="{{ route('contact.index') }}">Nous contacter</a></li>
                </ul>
            </div>
            <div>
                <h3>Informations</h3>
                <ul>
                    <li><a href="{{ route('about') }}">Qui sommes-nous ?</a></li>
                    <li><a href="{{ route('press') }}">Presse et partage</a></li>
                    <li><a href="{{ route('legal.terms') }}">Conditions d’utilisation</a></li>
                    <li><a href="{{ route('legal.privacy') }}">Confidentialité</a></li>
                    <li><a href="{{ route('legal.cookies') }}">Cookies</a></li>
                    <li><a href="{{ route('legal.platform-rules') }}">Règles de la marketplace</a></li>
                    <li><a href="{{ route('public.provider-offers') }}">Offres prestataires</a></li>
                    <li><a href="{{ route('legal.pro-terms') }}">Conditions Espace PRO</a></li>
                    <li><a href="{{ route('legal.mentions') }}">Mentions légales</a></li>
                </ul>
            </div>
            <div>
                <h3>Contact</h3>
                <ul>
                    <li><a href="{{ route('contact.index') }}"><i class="fas fa-paper-plane" aria-hidden="true"></i>Formulaire de contact</a></li>
                    @if(config('site.support_email'))
                        <li><a href="mailto:{{ config('site.support_email') }}"><i class="fas fa-envelope" aria-hidden="true"></i>{{ config('site.support_email') }}</a></li>
                    @endif
                    @if(config('site.contact_phone'))
                        <li><a href="tel:{{ preg_replace('/\s+/', '', config('site.contact_phone')) }}"><i class="fas fa-phone" aria-hidden="true"></i>{{ config('site.contact_phone') }}</a></li>
                    @endif
                    @if(config('site.contact_location'))
                        <li><span><i class="fas fa-map-marker-alt" aria-hidden="true"></i>{{ config('site.contact_location') }}</span></li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="ph-footer__bottom">
            <span>&copy; {{ date('Y') }} {{ config('app.name', 'Prokejem') }}. Tous droits réservés.</span>
        </div>
    </div>
</footer>
