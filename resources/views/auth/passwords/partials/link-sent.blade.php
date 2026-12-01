{{--
    Confirmation d'envoi du lien, en deux blocs distincts :
      vert  = ce qui vient de se passer, avec l'adresse exacte
      ambre = ce que l'utilisateur peut avoir à faire
    Le formulaire n'est plus affiché : pour une autre adresse, le lien
    « Saisir une autre adresse » rouvre la page vide.
--}}
<div class="alert border-0 mb-3" role="alert" style="background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%); color: #166534; border-radius: 18px; padding: 1rem 1.1rem;">
    <div class="d-flex align-items-start gap-3">
        <div class="pk-reset-alert__icon" style="width: 42px; height: 42px; border-radius: 14px; background: rgba(22, 101, 52, 0.1); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
            <i class="fas fa-circle-check"></i>
        </div>
        <div style="min-width: 0;">
            <div class="fw-bold mb-1">Lien envoyé</div>

            @if (session('reset_link_email'))
                <div>Nous venons d'envoyer le lien de réinitialisation à&nbsp;:</div>
                {{-- Les balises email_off sont des commentaires HTML, pas Blade : elles demandent
                     à Cloudflare (Scrape Shield) de ne pas masquer l'adresse saisie. --}}
                <div class="fw-bold mt-2"
                     style="display: inline-block; max-width: 100%; padding: 0.45rem 0.85rem; background: rgba(255,255,255,0.75); border: 1px solid rgba(22,101,52,0.22); border-radius: 10px; overflow-wrap: anywhere; line-height: 1.4;">
                    <i class="fas fa-envelope me-2" style="opacity: 0.7;"></i><!--email_off-->{{ session('reset_link_email') }}<!--/email_off-->
                </div>
                <div class="small mt-2" style="opacity: 0.85;">
                    Ce n'est pas la bonne adresse&nbsp;? <a href="{{ route('password.request') }}" class="fw-semibold" style="color: #166534; white-space: nowrap;" data-reset-other-address>Saisir une autre adresse</a>
                </div>
            @else
                <div>{{ session('status') }}</div>
            @endif
        </div>
    </div>
</div>

{{-- Le terme « courriers indésirables » est le mot que l'utilisateur doit repérer : il porte l'emphase. --}}
<div class="mb-4" role="note"
     style="background: #fffbeb; border: 1px solid #fde68a; color: #78350f; border-radius: 18px; padding: 0.9rem 1.1rem;">
    <div class="d-flex align-items-start gap-3">
        <div class="pk-reset-alert__icon" style="width: 34px; height: 34px; border-radius: 11px; background: rgba(180,83,9,0.12); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
            <i class="fas fa-folder-open" style="color: #b45309;"></i>
        </div>
        <div style="font-size: 0.92rem; line-height: 1.6;">
            Le message peut mettre une minute à arriver. Si vous ne le voyez pas dans
            votre boîte de réception, regardez dans vos
            <strong style="color: #9a3412;">courriers indésirables</strong>
            <span style="opacity: 0.85;">(dossier «&nbsp;Spam&nbsp;» chez certains fournisseurs)</span>.
        </div>
    </div>
</div>
