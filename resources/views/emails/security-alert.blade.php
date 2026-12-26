@if($simulation)
TEST AUTOMATIQUE · Aucun incident réel

Prokejem a détecté cinq refus de connexion simulés sur un même compte de test le {{ $time }} (heure de Mayotte).
Le contrôle automatique a déclenché ce message alors que le compte administrateur principal était déconnecté.
Aucune action de votre part n’est nécessaire.
@elseif($signals)
Prokejem a détecté une activité à vérifier le {{ $time }} (heure de Mayotte).

@foreach($signals as [$limit, $label])
• {{ $label }} · au moins {{ $limit }} tentatives en 10 minutes.
@endforeach

Ces tentatives ne suffisent pas à établir qu’un compte a été compromis.
Consultez « Activité et sécurité » dans l’administration pour examiner les événements des 48 dernières heures.
@else
Cet e-mail de test confirme que vous pouvez recevoir les alertes de sécurité de Prokejem, même après avoir fermé votre navigateur.
Aucun incident n’a déclenché ce test.
@endif

{!! route('admin.security-activity') !!}

La connexion au compte administrateur reste obligatoire. Ne communiquez jamais de mot de passe ou de code par e-mail.

L’équipe Prokejem
