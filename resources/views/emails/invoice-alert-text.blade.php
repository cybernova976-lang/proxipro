{!! $signal['title'] !!}

{!! $signal['message'] !!}

@foreach($details as $label => $detail)
{!! $label !!} · {!! \Illuminate\Support\Str::limit(preg_replace('/[\r\n\t]+/u', ' ', strip_tags((string) $detail)), 100) !!}
@endforeach

Retrouvez les détails dans votre espace Prokejem
{!! $signal['action_url'] !!}

Ce lien ouvre votre espace sécurisé. Aucune opération ne peut être validée par e-mail.

L’équipe Prokejem
{!! config('mail.reply_to.address') !!}
