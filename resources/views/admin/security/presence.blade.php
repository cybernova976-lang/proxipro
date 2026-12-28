<div class="member-reading">
    <span class="guest-stamp"><span data-member-status>Relevé à</span> <time data-checked-at>{{ $now->copy()->timezone('Indian/Mayotte')->format('H:i:s') }}</time></span>
    <span>Heure de Mayotte</span>
</div>
<div data-online-profiles>@include('admin.security.online-profiles')</div>
<details class="guest-help mt-3">
    <summary>Comment lire la présence des membres ?</summary>
    <p>Chaque membre apparaît une seule fois. La rubrique correspond au dernier onglet actif encore visible. La durée couvre sa présence continue, même s’il change de page.</p>
    <p>Une rubrique masquée indique un choix de confidentialité du membre ou de son navigateur. Si la page est à recharger, le membre utilise une ancienne version. Aucun titre de document, destinataire ou contenu privé n’apparaît ici.</p>
    <p>Pour une assistance, le membre peut <a href="{{ route('tools.index') }}#partage-rubrique">partager sa rubrique pendant 10 minutes</a> depuis son propre appareil. Seul le membre peut lancer ce partage.</p>
    <p>Sans nouveau signal pendant 75 secondes, le membre disparaît de la liste. Le compte principal et les administrateurs invisibles sont exclus.</p>
</details>
