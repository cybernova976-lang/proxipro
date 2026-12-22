@if(\App\Services\ProfessionalArchive::hasDocuments(auth()->user()))
    <div class="alert alert-warning mb-3">
        <strong>Avant de fermer votre compte</strong>
        <p>Récupérez vos pièces, vos originaux électroniques et leurs journaux. Pensez aussi à vos brouillons, exclus des exports. Arrêter seulement l’abonnement préserve l’accès aux archives.</p>
        <a class="btn btn-outline-dark mb-3" href="{{ route('pro.einvoices.archives') }}">Récupérer mes documents</a>
        <label class="d-flex align-items-start gap-2">
            <input type="checkbox" class="form-check-input flex-shrink-0" name="confirm_archive_loss" value="1" required>
            <span>Je comprends que la fermeture supprime mes copies Prokejem et me fait perdre l’accès à mes documents professionnels.</span>
        </label>
    </div>
@endif
