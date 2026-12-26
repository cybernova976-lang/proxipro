{{ $headline }}
{{ $time }} (heure de Mayotte)
@foreach($info['reasons'] ?? [] as $reason)
• {{ $reason }}
@endforeach
@if(isset($info['browser']))
{{ $info['browser'] }} · Réseau {{ $info['network'] }} · Pays estimé {{ $info['country'] ?? 'indéterminé' }}
Une connexion mobile ou un VPN peut modifier le réseau et le pays estimé.
@endif
@if(isset($info['method']))
Accès par {{ ['google' => 'Google', 'password' => 'mot de passe', 'recovery' => 'code de secours', 'passkey' => 'clé d’accès'][$info['method']] ?? 'vérification renforcée' }}.
@endif
@if($reportUrl)

Si vous reconnaissez cette activité, vous pouvez ignorer ce message.
Ce n’est pas vous ? Confirmez le blocage de toutes les sessions depuis cette page Prokejem, valable 24 heures.
{!! $reportUrl !!}
@else

Consultez Prokejem depuis votre navigateur habituel pour vérifier votre compte.
@endif

Ne communiquez jamais vos codes. L’équipe Prokejem ne vous les demandera pas.
