{{--
    Invitation à décrire son besoin après les offres du flux client.
    Avec 4 offres, un bandeau apparaît sous les deux paires sur grand écran.
    Avec 5 offres, l’invitation occupe la dernière place de la grille.
--}}
<article class="pk-feed-filler{{ ($pkFillerWide ?? false) ? ' pk-feed-filler--wide' : '' }}" aria-labelledby="pkFeedFillerTitle">
    <img src="{{ asset('img/pk-situations/autre-besoin.svg') }}" alt="" width="44" height="44">
    <h3 id="pkFeedFillerTitle">Vous ne trouvez pas votre service ?</h3>
    <p>Décrivez votre besoin en quelques questions : les prestataires {{ ($pkTerritory ?? null) ? $pkTerritory->withDe() : 'inscrits' }} pourront vous faire une proposition.</p>
    <a class="pk-btn-outline" href="{{ route('demand.create') }}">Décrire mon besoin</a>
</article>
