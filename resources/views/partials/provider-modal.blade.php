@php
    $providerSubscriptionPlans = \App\Support\ProviderSubscriptionPlans::active();
@endphp

{{-- Modal Devenir Prestataire --}}
<div class="modal fade" id="becomeProviderModal" tabindex="-1" aria-labelledby="becomeProviderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content provider-modal-content">
            <!-- Header -->
            <div class="modal-header provider-modal-header">
                <div class="provider-modal-title-wrapper">
                    <div class="provider-modal-icon">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div>
                        <h5 class="modal-title" id="becomeProviderModalLabel">
                            @if(Auth::user()->is_service_provider)
                                Gérer mes services
                            @else
                                Devenir pro
                            @endif
                        </h5>
                        <p class="provider-modal-subtitle" aria-live="polite">
                            @if(Auth::user()->is_service_provider)
                                Modifiez vos compétences et domaines d'expertise
                            @else
                                Proposez vos services et apparaissez dans les recherches
                            @endif
                        </p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            
            <!-- Body -->
            <div class="modal-body provider-modal-body">
                <!-- Step Indicator -->
                <div class="provider-steps" id="providerSteps">
                    <div class="provider-step active" data-step="1">
                        <div class="step-number">1</div>
                        <span class="step-label">Profil</span>
                    </div>
                    <div class="step-connector"></div>
                    <div class="provider-step" data-step="2">
                        <div class="step-number">2</div>
                        <span class="step-label">Catégories</span>
                    </div>
                    <div class="step-connector"></div>
                    <div class="provider-step" data-step="3">
                        <div class="step-number">3</div>
                        <span class="step-label">Détails</span>
                    </div>
                    <div class="step-connector"></div>
                    <div class="provider-step" data-step="4">
                        <div class="step-number">4</div>
                        <span class="step-label">Abonnement</span>
                    </div>
                    <div class="step-connector"></div>
                    <div class="provider-step" data-step="5">
                        <div class="step-number">5</div>
                        <span class="step-label">Récapitulatif</span>
                    </div>
                </div>

                <!-- Step 1: Informations personnelles -->
                <div class="provider-step-content active" id="step0Content">
                    <h6 class="step-title">
                        <i class="fas fa-user-edit"></i>
                        Vérifiez vos informations personnelles
                    </h6>
                    <p class="step-description">
                        Avant de proposer vos services, assurez-vous que vos informations sont complètes. 
                        Les champs marqués d'un <span class="text-danger">*</span> sont obligatoires.
                    </p>
                    
                    <div class="profile-info-form" style="background: white; border-radius: 14px; padding: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.04);">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" style="font-size: 0.88rem;">
                                    <i class="fas fa-user text-primary me-1"></i>Nom complet <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" id="providerProfileName" 
                                       value="{{ Auth::user()->name }}" 
                                       placeholder="Votre nom complet" required
                                       style="border-radius: 10px; padding: 10px 14px;">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" style="font-size: 0.88rem;">
                                    <i class="fas fa-envelope text-primary me-1"></i>Email
                                </label>
                                <input type="email" class="form-control" 
                                       value="{{ Auth::user()->email }}" disabled
                                       style="border-radius: 10px; padding: 10px 14px; background: #f1f5f9;">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold" style="font-size: 0.88rem;">
                                    <i class="fas fa-camera text-info me-1"></i>Photo de profil <span class="text-danger">*</span>
                                </label>
                                <div class="provider-avatar-picker" id="providerAvatarPicker">
                                    <div class="provider-avatar-preview" id="providerAvatarPreview">
                                        @if(Auth::user()->avatar)
                                            <img src="{{ storage_url(Auth::user()->avatar) }}" alt="{{ Auth::user()->name }}">
                                        @else
                                            <i class="fas fa-user"></i>
                                        @endif
                                    </div>
                                    <div class="provider-avatar-copy">
                                        <strong>Ajoutez une photo claire</strong>
                                        <span>Un visage, logo ou visuel professionnel améliore la confiance avant contact.</span>
                                    </div>
                                    <label class="provider-avatar-action">
                                        <i class="fas fa-upload"></i> Choisir
                                        <input type="file" id="providerProfileAvatar" accept="image/jpeg,image/png,image/jpg,image/webp">
                                    </label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" style="font-size: 0.88rem;">
                                    <i class="fas fa-phone text-success me-1"></i>Téléphone <span class="text-danger">*</span>
                                </label>
                                <input type="tel" class="form-control" id="providerProfilePhone" 
                                       value="{{ Auth::user()->phone }}" 
                                       placeholder="Ex: +33 6 12 34 56 78" required
                                       style="border-radius: 10px; padding: 10px 14px;">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" style="font-size: 0.88rem;">
                                    <i class="fas fa-map-marker-alt text-danger me-1"></i>Ville <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" id="providerProfileCity" 
                                       value="{{ Auth::user()->city ?? Auth::user()->detected_city }}" 
                                       placeholder="Votre ville" required
                                       style="border-radius: 10px; padding: 10px 14px;">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" style="font-size: 0.88rem;">
                                    <i class="fas fa-globe text-info me-1"></i>Pays / Département <span class="text-danger">*</span>
                                </label>
                                <input type="text" class="form-control" id="providerProfileCountry" 
                                       value="{{ Auth::user()->country ?? Auth::user()->detected_country ?? 'France' }}" 
                                       placeholder="Votre pays ou département" required
                                       style="border-radius: 10px; padding: 10px 14px;">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" style="font-size: 0.88rem;">
                                    <i class="fas fa-mail-bulk text-secondary me-1"></i>Code postal
                                </label>
                                <input type="text" class="form-control" id="providerProfilePostalCode" 
                                       value="{{ Auth::user()->postal_code }}" 
                                       placeholder="Ex: 75001"
                                       style="border-radius: 10px; padding: 10px 14px;">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold" style="font-size: 0.88rem;">
                                    <i class="fas fa-home text-warning me-1"></i>Adresse complète
                                </label>
                                <input type="text" class="form-control" id="providerProfileAddress" 
                                       value="{{ Auth::user()->address }}" 
                                       placeholder="Numéro et nom de rue"
                                       style="border-radius: 10px; padding: 10px 14px;">
                            </div>
                        </div>

                        <div class="alert mt-3 mb-0" style="background: linear-gradient(135deg, #fefce8, #fef9c3); border: 1px solid #fde047; border-radius: 12px; padding: 12px 16px; display: flex; align-items: flex-start; gap: 10px;">
                            <i class="fas fa-info-circle" style="color: #ca8a04; margin-top: 2px; flex-shrink: 0;"></i>
                            <div style="font-size: 0.85rem; color: #854d0e;">
                                Ces informations seront visibles sur votre profil prestataire et permettront aux clients de vous contacter.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Sélection des catégories -->
                <div class="provider-step-content" id="step1Content">
                    <h6 class="step-title">
                        <i class="fas fa-th-large"></i>
                        Sélectionnez vos domaines d'expertise
                    </h6>
                    <p class="step-description">
                        Choisissez les catégories correspondant à vos compétences. 
                        Vous pouvez sélectionner plusieurs catégories si vous êtes polyvalent.
                    </p>
                    
                    <div class="categories-grid" id="categoriesGrid">
                        <!-- Chargé dynamiquement via JS -->
                        <div class="loading-categories">
                            <i class="fas fa-spinner fa-spin"></i>
                            <span>Chargement des catégories...</span>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Sélection des sous-catégories et détails -->
                <div class="provider-step-content" id="step2Content">
                    <h6 class="step-title">
                        <i class="fas fa-list-check"></i>
                        Précisez vos services
                    </h6>
                    <p class="step-description">
                        Pour chaque catégorie sélectionnée, choisissez les services spécifiques que vous proposez.
                    </p>
                    
                    <div class="selected-categories-detail" id="selectedCategoriesDetail">
                        <!-- Généré dynamiquement -->
                    </div>
                </div>

                <!-- Step 4: Abonnement -->
                <div class="provider-step-content" id="step3Content">
                    <h6 class="step-title">
                        <i class="fas fa-crown"></i>
                        {{ $proSubscriptionsEnabled ? 'Choisissez votre abonnement' : 'Abonnement Premium momentanément indisponible' }}
                    </h6>
                    <p class="step-description">
                        {{ $proSubscriptionsEnabled ? 'Présentez chaque offre avec quatre photos et bénéficiez de tarifs réduits sur les boosts.' : 'La souscription en ligne est suspendue pour le moment : aucun paiement n’est demandé. Vous pouvez activer votre profil prestataire.' }}
                    </p>

                    @if($proSubscriptionsEnabled)
                    <div class="subscription-plans-grid">
                        @foreach($providerSubscriptionPlans as $planKey => $plan)
                            <div class="plan-card {{ !empty($plan['recommended']) ? 'plan-recommended' : '' }}" data-plan="{{ $planKey }}" onclick="selectPlan('{{ $planKey }}')">
                                @if(!empty($plan['badge']))
                                    <div class="plan-badge">{{ $plan['badge'] }}</div>
                                @endif
                                <div class="plan-header-label">{{ $plan['label'] }}</div>
                                <div class="plan-price">{{ $plan['price'] }}</div>
                                <div class="plan-period">
                                    {{ $plan['period'] }}
                                    @if(!empty($plan['original_price']))
                                        <span class="plan-original-price">{{ $plan['original_price'] }}</span>
                                    @endif
                                </div>
                                @if(!empty($plan['subtitle']))
                                    <div class="plan-subtitle">{{ $plan['subtitle'] }}</div>
                                @endif
                                <ul class="plan-features">
                                    @foreach($plan['features'] as $feature)
                                        <li><i class="{{ !empty($plan['recommended']) ? 'fas fa-star' : 'fas fa-check' }}"></i> {{ $feature }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                    @else
                    <div class="alert alert-success border-0 text-center">
                        <i class="fas fa-check-circle me-1"></i> Aucun paiement ni abonnement automatique.
                    </div>
                    @endif

                    <div class="skip-subscription-wrapper" style="text-align:center;margin-top:16px;">
                        <button type="button" class="btn btn-outline-secondary" onclick="skipSubscription()" style="font-size:0.92rem;padding:10px 28px;border-radius:10px;border:2px solid #cbd5e1;font-weight:600;">
                            <i class="fas {{ $proSubscriptionsEnabled ? 'fa-forward' : 'fa-check' }}"></i><span translate="no">{{ $proSubscriptionsEnabled ? 'Continuer sans abonnement' : 'Activer mon profil' }}</span>
                        </button>
                        <p class="skip-note" style="font-size:0.8rem;color:#94a3b8;margin-top:8px;">{{ $proSubscriptionsEnabled ? 'Vous pourrez souscrire à tout moment depuis votre espace pro.' : 'Aucun abonnement ne sera activé automatiquement.' }}</p>
                    </div>
                </div>

                <!-- Step 5: Récapitulatif complet et confirmation -->
                <div class="provider-step-content" id="step4Content">
                    <h6 class="step-title">
                        <i class="fas fa-check-double"></i>
                        Récapitulatif complet
                    </h6>
                    <p class="step-description">
                        Vérifiez attentivement vos informations personnelles et vos services avant de valider votre inscription.
                    </p>
                    
                    <div class="services-summary" id="servicesSummary">
                        <!-- Généré dynamiquement -->
                    </div>
                    
                    <div class="alert" style="background: linear-gradient(135deg, #eff6ff, #dbeafe); border: 1px solid #93c5fd; border-radius: 12px; padding: 14px 18px; margin-bottom: 16px; display: flex; align-items: flex-start; gap: 10px;">
                        <i class="fas fa-info-circle" style="color: #2563eb; margin-top: 2px; flex-shrink: 0;"></i>
                        <div style="font-size: 0.88rem; color: #1e40af;">
                            <strong>Note :</strong> Ces informations s'ajouteront à votre profil existant. Vos catégories et services déjà enregistrés ne seront pas supprimés. Vous pouvez les modifier à tout moment depuis votre profil.
                        </div>
                    </div>

                    <div class="provider-benefits">
                        <h6><i class="fas fa-gift"></i> Avantages du statut Prestataire</h6>
                        <ul>
                            <li><i class="fas fa-check text-success"></i> Apparaître dans les recherches de professionnels</li>
                            <li><i class="fas fa-check text-success"></i> Recevoir des demandes de service directes</li>
                            <li><i class="fas fa-check text-success"></i> Badge "Prestataire" sur votre profil</li>
                            <li><i class="fas fa-check text-success"></i> Accès aux outils de gestion de services</li>
                        </ul>
                    </div>
                </div>

                <!-- Messages d'erreur -->
                <div class="provider-error-message" id="providerErrorMessage" style="display: none;">
                    <i class="fas fa-exclamation-circle"></i>
                    <span id="providerErrorText"></span>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="modal-footer provider-modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times"></i><span translate="no">Annuler</span>
                </button>
                
                <div class="footer-nav-buttons">
                    <button type="button" class="btn btn-secondary" id="btnPrevStep" style="display: none;">
                        <i class="fas fa-arrow-left"></i><span translate="no">Retour</span>
                    </button>
                    <button type="button" class="btn btn-primary" id="btnNextStep">
                        <span translate="no">Continuer</span><i class="fas fa-arrow-right"></i>
                    </button>
                    <button type="button" class="btn btn-success" id="btnSubmitProvider" style="display: none;">
                        <i class="fas fa-check"></i><span translate="no">Confirmer</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* ===== MODAL DEVENIR PRESTATAIRE ===== */
.provider-modal-content {
    border: none;
    border-radius: 20px;
    overflow: hidden;
}

.provider-modal-header {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
    padding: 24px;
    border: none;
}

.provider-modal-title-wrapper {
    display: flex;
    align-items: center;
    gap: 16px;
}

.provider-modal-icon {
    width: 56px;
    height: 56px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
}

.provider-modal-header .modal-title {
    font-size: 1.4rem;
    font-weight: 700;
    margin: 0;
}

.provider-modal-subtitle {
    margin: 4px 0 0;
    font-size: 0.9rem;
    opacity: 0.9;
}

.provider-modal-header .btn-close {
    filter: brightness(0) invert(1);
    opacity: 0.8;
}

.provider-modal-body {
    padding: 24px;
    background: #f8fafc;
    max-height: 60vh;
    overflow-y: auto;
}

.provider-avatar-picker {
    display: grid;
    grid-template-columns: 56px minmax(0, 1fr) auto;
    align-items: center;
    gap: 14px;
    padding: 14px;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    background: #f8fafc;
}

.provider-avatar-picker.is-missing {
    border-color: #ef4444;
    box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.1);
}

.provider-avatar-preview {
    width: 56px;
    height: 56px;
    border-radius: 14px;
    overflow: hidden;
    background: linear-gradient(135deg, #e0f2fe, #eef2ff);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #64748b;
    flex-shrink: 0;
}

.provider-avatar-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.provider-avatar-copy {
    min-width: 0;
}

.provider-avatar-copy strong {
    display: block;
    color: #1e293b;
    font-size: 0.9rem;
}

.provider-avatar-copy span {
    display: block;
    color: #64748b;
    font-size: 0.78rem;
    line-height: 1.35;
    margin-top: 2px;
}

.provider-avatar-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 38px;
    padding: 0 14px;
    border-radius: 10px;
    border: 1px solid #bae6fd;
    background: #f0f9ff;
    color: #0369a1;
    font-size: 0.82rem;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
}

.provider-avatar-action:hover {
    background: #e0f2fe;
}

.provider-avatar-action input {
    display: none;
}

/* Steps Indicator */
.provider-steps {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin-bottom: 30px;
    padding: 16px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
}

.provider-step {
    display: flex;
    align-items: center;
    gap: 8px;
    opacity: 0.5;
    transition: all 0.3s;
}

.provider-step.active {
    opacity: 1;
}

.provider-step.completed {
    opacity: 1;
}

.step-number {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: #e2e8f0;
    color: #64748b;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.9rem;
    transition: all 0.3s;
}

.provider-step.active .step-number {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
}

.provider-step.completed .step-number {
    background: #10b981;
    color: white;
    font-size: 0;
}

.provider-step.completed .step-number::after {
    content: '✓';
    font-size: 0.8rem;
}

.step-label {
    font-size: 0.85rem;
    font-weight: 600;
    color: #475569;
}

.step-connector {
    width: 40px;
    height: 2px;
    background: #e2e8f0;
}

/* Step Content */
.provider-step-content {
    display: none;
}

.provider-step-content.active {
    display: block;
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.step-title {
    font-size: 1.1rem;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.step-title i {
    color: #10b981;
}

.step-description {
    color: #64748b;
    font-size: 0.9rem;
    margin-bottom: 24px;
}

/* Categories Grid */
.categories-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 12px;
}

.category-card {
    background: white;
    border: 2px solid #e2e8f0;
    border-radius: 14px;
    padding: 16px;
    cursor: pointer;
    transition: all 0.2s;
    text-align: center;
}

.category-card:hover {
    border-color: #10b981;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);
}

.category-card.selected {
    border-color: #10b981;
    background: linear-gradient(135deg, #ecfdf5, #d1fae5);
}

.category-card.selected .category-check {
    display: flex;
}

.category-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    margin: 0 auto 10px;
    color: white;
}

.category-name {
    font-weight: 600;
    font-size: 0.9rem;
    color: #1e293b;
    margin-bottom: 4px;
}

.category-count {
    font-size: 0.75rem;
    color: #64748b;
}

.category-check {
    display: none;
    position: absolute;
    top: 8px;
    right: 8px;
    width: 24px;
    height: 24px;
    background: #10b981;
    color: white;
    border-radius: 50%;
    align-items: center;
    justify-content: center;
    font-size: 0.7rem;
}

.category-card {
    position: relative;
}

/* Selected Categories Detail (Step 2) */
.selected-categories-detail {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.category-detail-section {
    background: white;
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
}

.category-detail-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e2e8f0;
}

.category-detail-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.1rem;
    color: white;
}

.category-detail-title {
    font-weight: 700;
    font-size: 1rem;
    color: #1e293b;
    margin: 0;
}

.subcategories-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.subcategory-chip {
    padding: 8px 14px;
    border: 2px solid #e2e8f0;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 500;
    color: #475569;
    cursor: pointer;
    transition: all 0.2s;
    background: white;
}

.subcategory-chip:hover {
    border-color: #10b981;
    color: #10b981;
}

.subcategory-chip.selected {
    border-color: #10b981;
    background: #10b981;
    color: white;
}

/* Experience input for each subcategory */
.subcategory-experience {
    display: none;
    margin-top: 12px;
    padding: 12px;
    background: #f8fafc;
    border-radius: 10px;
}

.subcategory-chip.selected + .subcategory-experience {
    display: block;
}

.experience-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 8px;
    padding: 8px 12px;
    background: white;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
}

.experience-row label {
    font-size: 0.85rem;
    color: #475569;
    white-space: nowrap;
}

.experience-row input[type="number"] {
    width: 70px;
    padding: 6px 10px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    font-size: 0.9rem;
}

.experience-row textarea {
    flex: 1;
    padding: 8px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    font-size: 0.85rem;
    resize: none;
    min-height: 60px;
}

/* Services Summary (Step 3) */
.services-summary {
    background: white;
    border-radius: 14px;
    padding: 20px;
    margin-bottom: 20px;
}

.summary-service-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f1f5f9;
}

.summary-service-item:last-child {
    border-bottom: none;
}

.summary-service-icon {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.9rem;
    color: white;
    flex-shrink: 0;
}

.summary-service-info h6 {
    font-weight: 600;
    font-size: 0.95rem;
    color: #1e293b;
    margin: 0 0 4px;
}

.summary-service-info p {
    font-size: 0.8rem;
    color: #64748b;
    margin: 0;
}

.summary-service-badge {
    font-size: 0.7rem;
    padding: 3px 8px;
    border-radius: 10px;
    background: #e2e8f0;
    color: #475569;
    margin-left: auto;
}

/* Provider Benefits */
.provider-benefits {
    background: linear-gradient(135deg, #ecfdf5, #d1fae5);
    border-radius: 14px;
    padding: 20px;
    border: 1px solid #a7f3d0;
}

.provider-benefits h6 {
    font-weight: 700;
    color: #166534;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.provider-benefits ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.provider-benefits li {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 0;
    font-size: 0.9rem;
    color: #166534;
}

/* Subscription Plans */
.subscription-plans-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    margin-bottom: 20px;
}

.plan-card {
    background: white;
    border: 2px solid #e2e8f0;
    border-radius: 16px;
    padding: 24px 18px;
    cursor: pointer;
    transition: all 0.25s;
    text-align: center;
    position: relative;
}

.plan-card:hover {
    border-color: #10b981;
    transform: translateY(-3px);
    box-shadow: 0 8px 20px rgba(16, 185, 129, 0.15);
}

.plan-card.selected {
    border-color: #10b981;
    background: linear-gradient(135deg, #ecfdf5, #d1fae5);
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
}

.plan-recommended {
    border-color: #6366f1;
}

.plan-recommended:hover {
    border-color: #6366f1;
    box-shadow: 0 8px 20px rgba(99, 102, 241, 0.2);
}

.plan-recommended.selected {
    border-color: #6366f1;
    background: linear-gradient(135deg, #eef2ff, #e0e7ff);
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
}

.plan-badge {
    position: absolute;
    top: -12px;
    left: 50%;
    transform: translateX(-50%);
    background: linear-gradient(135deg, #6366f1, #8b5cf6);
    color: white;
    padding: 4px 14px;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.5px;
    white-space: nowrap;
}

.plan-header-label {
    font-size: 1.1rem;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 8px;
}

.plan-price {
    font-size: 2.2rem;
    font-weight: 800;
    color: #10b981;
    line-height: 1;
}

.plan-recommended .plan-price {
    color: #6366f1;
}

.plan-period {
    font-size: 0.85rem;
    color: #64748b;
    margin-bottom: 8px;
}

.plan-original-price {
    text-decoration: line-through;
    color: #94a3b8;
    font-size: 0.78rem;
    margin-left: 4px;
}

.plan-subtitle {
    font-size: 0.78rem;
    color: #059669;
    font-weight: 600;
    margin: 2px 0 14px;
}

.plan-features {
    list-style: none;
    padding: 0;
    margin: 0;
    text-align: left;
}

.plan-features li {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 5px 0;
    font-size: 0.82rem;
    color: #475569;
}

.plan-features li i {
    color: #10b981;
    font-size: 0.75rem;
    flex-shrink: 0;
}

.plan-recommended .plan-features li i {
    color: #f59e0b !important;
}

.skip-subscription-wrapper {
    text-align: center;
    margin-top: 8px;
}

.skip-subscription-wrapper .btn-link {
    font-size: 0.85rem;
    text-decoration: none;
}

.skip-subscription-wrapper .skip-note {
    font-size: 0.75rem;
    color: #94a3b8;
    margin-top: 4px;
}

@media (max-width: 576px) {
    .subscription-plans-grid {
        grid-template-columns: 1fr;
    }
}

/* Error Message */
.provider-error-message {
    background: #fef2f2;
    color: #dc2626;
    padding: 12px 16px;
    border-radius: 10px;
    margin-top: 16px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 0.9rem;
}

/* Footer */
.provider-modal-footer {
    padding: 16px 24px;
    background: white;
    border-top: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    gap: 12px;
}

.footer-nav-buttons {
    display: flex;
    gap: 10px;
}

.provider-modal-footer .btn {
    padding: 10px 20px;
    font-weight: 600;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    line-height: 1.2;
}

.provider-modal-footer .btn i,
.skip-subscription-wrapper .btn i {
    line-height: 1;
    margin: 0 !important;
}

.skip-subscription-wrapper .btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.provider-modal-footer .btn-primary {
    background: linear-gradient(135deg, #3b82f6, #2563eb);
    border: none;
}

.provider-modal-footer .btn-success {
    background: linear-gradient(135deg, #10b981, #059669);
    border: none;
}

/* Loading */
.loading-categories {
    grid-column: 1 / -1;
    text-align: center;
    padding: 40px;
    color: #64748b;
}

.loading-categories i {
    font-size: 2rem;
    color: #10b981;
    margin-bottom: 12px;
    display: block;
}

/* Responsive */
@media (max-width: 992px) {
    .provider-steps {
        justify-content: space-between;
        gap: 3px;
    }

    .step-label {
        display: none;
    }

    .step-connector {
        width: clamp(10px, 4vw, 24px);
    }
}

@media (max-width: 768px) {
    #becomeProviderModal[data-start-at="categories"] .provider-modal-footer {
        padding: 12px;
        gap: 6px;
    }

    #becomeProviderModal[data-start-at="categories"] .provider-modal-footer .btn {
        padding-inline: 12px;
    }

    #becomeProviderModal[data-start-at="categories"] .provider-modal-footer.has-back > .btn-outline-secondary {
        display: none;
    }

    #becomeProviderModal[data-start-at="categories"] .provider-modal-footer.has-back .footer-nav-buttons {
        width: 100%;
        justify-content: space-between;
    }

    .provider-avatar-picker {
        grid-template-columns: 48px minmax(0, 1fr);
    }

    .provider-avatar-action {
        grid-column: 1 / -1;
        width: 100%;
    }

    .categories-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .provider-modal-body {
        padding: 16px;
    }
}
</style>

@php
    $providerCurrentUser = Auth::check()
        ? Auth::user()->only(['name', 'email', 'phone', 'city', 'country', 'address', 'postal_code', 'detected_city', 'detected_country', 'avatar'])
        : [];
@endphp

<script>
(function() {
    // State
    let currentStep = 1;
    const totalSteps = 5;
    let categoriesData = {};
    let selectedCategories = {};
    let selectedServices = [];
    let selectedPlan = null;
    let providerUserHasAvatar = Boolean(@json(Auth::check() ? Auth::user()->avatar : null));
    
    // User info for recap (editable copy)
    const currentUser = @json($providerCurrentUser);
    const providerSubscriptionPlans = @json($providerSubscriptionPlans);

    function getProviderPlanLabel(plan) {
        const config = providerSubscriptionPlans[plan];
        if (!config) return plan || '';

        return `${config.label || plan} (${config.price || ''}${config.period || ''})`;
    }
    
    // DOM Elements
    const modal = document.getElementById('becomeProviderModal');
    if (!modal) return;
    
    const stepsIndicator = document.getElementById('providerSteps');
    const subtitle = modal.querySelector('.provider-modal-subtitle');
    const defaultSubtitle = subtitle.textContent;
    const step0Content = document.getElementById('step0Content');
    const step1Content = document.getElementById('step1Content');
    const step2Content = document.getElementById('step2Content');
    const step3Content = document.getElementById('step3Content');
    const skipUnavailablePlans = () => modal.dataset.startAt === 'categories' && !step3Content.querySelector('.plan-card');
    const step4Content = document.getElementById('step4Content');
    const categoriesGrid = document.getElementById('categoriesGrid');
    const selectedCategoriesDetail = document.getElementById('selectedCategoriesDetail');
    const servicesSummary = document.getElementById('servicesSummary');
    const btnPrev = document.getElementById('btnPrevStep');
    const btnNext = document.getElementById('btnNextStep');
    const btnSubmit = document.getElementById('btnSubmitProvider');
    const errorMessage = document.getElementById('providerErrorMessage');
    const errorText = document.getElementById('providerErrorText');
    const providerAvatarInput = document.getElementById('providerProfileAvatar');
    const providerAvatarPreview = document.getElementById('providerAvatarPreview');
    const providerAvatarPicker = document.getElementById('providerAvatarPicker');
    
    modal.addEventListener('show.bs.modal', () => {
        if (modal.dataset.startAt === 'categories') {
            // Conserver les trois étapes du parcours depuis l'en-tête.
            stepsIndicator.style.display = 'none';
            goToStep(2);
        }
        loadCategories();
    });
    
    // Navigation buttons
    btnNext.addEventListener('click', nextStep);
    btnPrev.addEventListener('click', prevStep);
    btnSubmit.addEventListener('click', submitProvider);

    if (providerAvatarInput && providerAvatarPreview) {
        providerAvatarInput.addEventListener('change', function() {
            const file = this.files && this.files[0] ? this.files[0] : null;
            if (!file) return;

            if (file.size > 5 * 1024 * 1024) {
                this.value = '';
                showError('La photo ne doit pas dépasser 5 Mo.');
                return;
            }

            const allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                this.value = '';
                showError('La photo doit être au format JPG, PNG ou WEBP.');
                return;
            }

            const reader = new FileReader();
            reader.onload = e => {
                providerAvatarPreview.innerHTML = `<img src="${e.target.result}" alt="Aperçu photo de profil">`;
            };
            reader.readAsDataURL(file);
            providerAvatarPicker?.classList.remove('is-missing');
            hideError();
        });
    }
    
    // Collect profile data from form inputs
    function collectProfileData() {
        const name = document.getElementById('providerProfileName');
        const phone = document.getElementById('providerProfilePhone');
        const city = document.getElementById('providerProfileCity');
        const country = document.getElementById('providerProfileCountry');
        const postalCode = document.getElementById('providerProfilePostalCode');
        const address = document.getElementById('providerProfileAddress');
        
        return {
            name: name ? name.value.trim() : '',
            phone: phone ? phone.value.trim() : '',
            city: city ? city.value.trim() : '',
            country: country ? country.value.trim() : '',
            postal_code: postalCode ? postalCode.value.trim() : '',
            address: address ? address.value.trim() : ''
        };
    }
    
    // Validate profile fields
    function validateProfile() {
        const profile = collectProfileData();
        const errors = [];
        
        if (!profile.name) errors.push('Le nom est obligatoire');
        if (!profile.phone) errors.push('Le téléphone est obligatoire pour que les clients puissent vous contacter');
        if (!profile.city) errors.push('La ville est obligatoire');
        if (!profile.country) errors.push('Le pays ou département est obligatoire');
        if (!providerUserHasAvatar && !(providerAvatarInput?.files?.length)) {
            errors.push('Ajoutez une photo de profil pour rassurer les clients');
        }
        
        return errors;
    }
    
    // Highlight missing fields
    function highlightMissingFields() {
        const fields = [
            { id: 'providerProfileName', required: true },
            { id: 'providerProfilePhone', required: true },
            { id: 'providerProfileCity', required: true },
            { id: 'providerProfileCountry', required: true }
        ];
        
        fields.forEach(f => {
            const el = document.getElementById(f.id);
            if (el && f.required && !el.value.trim()) {
                el.style.borderColor = '#ef4444';
                el.style.boxShadow = '0 0 0 3px rgba(239,68,68,0.1)';
            } else if (el) {
                el.style.borderColor = '';
                el.style.boxShadow = '';
            }
        });

        providerAvatarPicker?.classList.toggle('is-missing', !providerUserHasAvatar && !(providerAvatarInput?.files?.length));
    }
    
    let categoryRequest;
    async function loadCategories() {
        categoryRequest?.abort();
        categoryRequest = new AbortController();
        categoriesGrid.innerHTML = '<div class="loading-categories"><i class="fas fa-spinner fa-spin"></i><span>Chargement des catégories...</span></div>';

        // Une seule réponse pour afficher les métiers avec les choix déjà enregistrés.
        try {
            const response = await fetch('{{ route("service-provider.my-services") }}', { signal: categoryRequest.signal });
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error('Services indisponibles');
            categoriesData = data.categories;
            selectedCategories = {};
            data.services.forEach(service => {
                selectedCategories[service.main_category] ??= [];
                selectedCategories[service.main_category].push({
                    subcategory: service.subcategory,
                    experience_years: service.experience_years,
                    description: service.description
                });
            });
            renderCategories();
        } catch (error) {
            if (error.name === 'AbortError') return;
            categoriesGrid.innerHTML = '<div class="loading-categories">Chargement impossible. <button class="btn btn-link" type="button">Réessayer</button></div>';
            categoriesGrid.querySelector('button').addEventListener('click', loadCategories);
        }
    }
    
    function renderCategories() {
        let html = '';
        
        for (const [name, data] of Object.entries(categoriesData)) {
            const isSelected = selectedCategories[name] ? 'selected' : '';
            const safeName = name.replace(/'/g, "\\'");
            html += `
                <div class="category-card ${isSelected}" data-category="${name}" onclick="toggleCategory('${safeName}')">
                    <div class="category-check"><i class="fas fa-check"></i></div>
                    <div class="category-icon" style="background: ${data.color};">
                        <i class="${data.icon}"></i>
                    </div>
                    <div class="category-name">${name}</div>
                    <div class="category-count">${data.subcategories.length} services</div>
                </div>
            `;
        }
        
        categoriesGrid.innerHTML = html;
    }
    
    // Global function for onclick
    window.toggleCategory = function(categoryName) {
        const card = document.querySelector(`[data-category="${categoryName}"]`);
        
        if (selectedCategories[categoryName]) {
            delete selectedCategories[categoryName];
            card.classList.remove('selected');
        } else {
            selectedCategories[categoryName] = [];
            card.classList.add('selected');
        }
        
        hideError();
    };
    
    function renderSubcategoriesStep() {
        let html = '';
        
        for (const categoryName of Object.keys(selectedCategories)) {
            const categoryData = categoriesData[categoryName];
            if (!categoryData) continue;
            
            html += `
                <div class="category-detail-section">
                    <div class="category-detail-header">
                        <div class="category-detail-icon" style="background: ${categoryData.color};">
                            <i class="${categoryData.icon}"></i>
                        </div>
                        <h6 class="category-detail-title">${categoryName}</h6>
                    </div>
                    <div class="subcategories-grid">
            `;
            
            categoryData.subcategories.forEach(sub => {
                const existingService = selectedCategories[categoryName].find(s => s.subcategory === sub);
                const isSelected = existingService ? 'selected' : '';
                const safeCatName = categoryName.replace(/'/g, "\\'");
                const safeSub = sub.replace(/'/g, "\\'");
                
                html += `
                    <div class="subcategory-chip ${isSelected}" 
                         data-category="${categoryName}" 
                         data-subcategory="${sub}"
                         onclick="toggleSubcategory('${safeCatName}', '${safeSub}')">
                        ${sub}
                    </div>
                `;
            });
            
            html += '</div></div>';
        }
        
        if (html === '') {
            html = '<div class="text-center text-muted py-4">Aucune catégorie sélectionnée</div>';
        }
        
        selectedCategoriesDetail.innerHTML = html;
    }
    
    window.toggleSubcategory = function(categoryName, subcategory) {
        const chip = document.querySelector(`[data-category="${categoryName}"][data-subcategory="${subcategory}"]`);
        const existingIndex = selectedCategories[categoryName].findIndex(s => s.subcategory === subcategory);
        
        if (existingIndex >= 0) {
            selectedCategories[categoryName].splice(existingIndex, 1);
            chip.classList.remove('selected');
        } else {
            selectedCategories[categoryName].push({
                subcategory: subcategory,
                experience_years: 0,
                description: ''
            });
            chip.classList.add('selected');
        }
        
        hideError();
    };
    
    function renderSummary() {
        let html = '';
        let totalServices = 0;
        const profile = collectProfileData();
        
        // Personal info recap with edit button
        html += `
            <div style="margin-bottom: 20px; padding: 18px; background: linear-gradient(135deg, #f0f9ff, #e0f2fe); border-radius: 14px; border: 1px solid #7dd3fc;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #0284c7, #0369a1); border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-user-circle" style="color: white; font-size: 1.1rem;"></i>
                        </div>
                        <strong style="color: #0c4a6e; font-size: 1rem;">Informations personnelles</strong>
                    </div>
                    <button type="button" onclick="goToStep(1)" class="btn btn-sm btn-outline-primary" style="border-radius: 8px; font-size: 0.78rem; display: inline-flex; align-items: center; gap: 6px;" translate="no">
                        <i class="fas fa-pen"></i><span>Modifier</span>
                    </button>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 0.88rem;">
                    <div style="padding: 8px 12px; background: rgba(255,255,255,0.7); border-radius: 8px;">
                        <span style="color: #64748b; font-size: 0.78rem; display: block;">Nom</span>
                        <strong style="color: #1e293b;">${profile.name || '—'}</strong>
                    </div>
                    <div style="padding: 8px 12px; background: rgba(255,255,255,0.7); border-radius: 8px;">
                        <span style="color: #64748b; font-size: 0.78rem; display: block;">Email</span>
                        <strong style="color: #1e293b;">${currentUser.email || '—'}</strong>
                    </div>
                    <div style="padding: 8px 12px; background: rgba(255,255,255,0.7); border-radius: 8px;">
                        <span style="color: #64748b; font-size: 0.78rem; display: block;">Téléphone</span>
                        <strong style="color: #1e293b;">${profile.phone || '<span class=&quot;text-danger&quot;>Non renseigné</span>'}</strong>
                    </div>
                    <div style="padding: 8px 12px; background: rgba(255,255,255,0.7); border-radius: 8px;">
                        <span style="color: #64748b; font-size: 0.78rem; display: block;">Ville</span>
                        <strong style="color: #1e293b;">${profile.city || '<span class=&quot;text-danger&quot;>Non renseigné</span>'}</strong>
                    </div>
                    <div style="padding: 8px 12px; background: rgba(255,255,255,0.7); border-radius: 8px;">
                        <span style="color: #64748b; font-size: 0.78rem; display: block;">Pays / Département</span>
                        <strong style="color: #1e293b;">${profile.country || '—'}</strong>
                    </div>
                    ${profile.postal_code ? `<div style="padding: 8px 12px; background: rgba(255,255,255,0.7); border-radius: 8px;">
                        <span style="color: #64748b; font-size: 0.78rem; display: block;">Code postal</span>
                        <strong style="color: #1e293b;">${profile.postal_code}</strong>
                    </div>` : ''}
                    ${profile.address ? `<div style="padding: 8px 12px; background: rgba(255,255,255,0.7); border-radius: 8px; grid-column: span 2;">
                        <span style="color: #64748b; font-size: 0.78rem; display: block;">Adresse</span>
                        <strong style="color: #1e293b;">${profile.address}</strong>
                    </div>` : ''}
                </div>
            </div>
        `;
        
        // Services recap with edit button
        html += `<div style="margin-bottom: 20px; padding: 18px; background: white; border-radius: 14px; border: 1px solid #e2e8f0; box-shadow: 0 2px 8px rgba(0,0,0,0.04);">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #10b981, #059669); border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                        <i class="fas fa-briefcase" style="color: white; font-size: 1.1rem;"></i>
                    </div>
                    <strong style="color: #1e293b; font-size: 1rem;">Services proposés</strong>
                </div>
                <button type="button" onclick="goToStep(2)" class="btn btn-sm btn-outline-success" style="border-radius: 8px; font-size: 0.78rem; display: inline-flex; align-items: center; gap: 6px;" translate="no">
                    <i class="fas fa-pen"></i><span>Modifier</span>
                </button>
            </div>`;
        
        for (const [categoryName, services] of Object.entries(selectedCategories)) {
            const categoryData = categoriesData[categoryName];
            if (!categoryData || services.length === 0) continue;
            
            html += `<div style="margin-bottom: 12px;">
                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                    <div style="width: 28px; height: 28px; border-radius: 7px; background: ${categoryData.color}; display: flex; align-items: center; justify-content: center; color: white; font-size: 0.75rem;">
                        <i class="${categoryData.icon}"></i>
                    </div>
                    <strong style="font-size: 0.9rem; color: #374151;">${categoryName}</strong>
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 6px; padding-left: 36px;">`;
            
            services.forEach(service => {
                totalServices++;
                html += `<span style="padding: 5px 12px; background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.2); border-radius: 20px; font-size: 0.82rem; color: #065f46; font-weight: 500;">${service.subcategory}</span>`;
            });
            
            html += `</div></div>`;
        }
        
        if (totalServices === 0) {
            html += '<div class="text-center text-muted py-3">Aucun service sélectionné</div>';
        } else {
            html = html.replace('Services proposés', `Services proposés <span style="font-size: 0.8rem; color: #64748b; font-weight: 400;">(${totalServices})</span>`);
        }
        
        html += '</div>';
        
        // Subscription recap
        if (selectedPlan) {
            const planLabel = getProviderPlanLabel(selectedPlan);
            html += `
                <div style="margin-top: 16px; padding: 14px; background: linear-gradient(135deg, rgba(16,185,129,0.06), rgba(5,150,105,0.06)); border-radius: 12px; border: 1px solid rgba(16,185,129,0.2);">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-crown" style="color: #059669; font-size: 1.2rem;"></i>
                        <div>
                            <strong style="color: #166534;">Abonnement ${planLabel}</strong>
                            <p style="margin: 0; font-size: 0.8rem; color: #64748b;">Accès complet aux outils professionnels</p>
                        </div>
                    </div>
                </div>
            `;
        } else {
            html += `
                <div style="margin-top: 16px; padding: 14px; background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <i class="fas fa-info-circle" style="color: #64748b;"></i>
                        <p style="margin: 0; font-size: 0.85rem; color: #64748b;">Sans abonnement — Vous pourrez souscrire plus tard depuis votre espace pro.</p>
                    </div>
                </div>
            `;
        }
        
        servicesSummary.innerHTML = html;
    }
    
    async function nextStep() {
        hideError();
        
        if (currentStep === 1) {
            // Validate profile fields
            const profileErrors = validateProfile();
            if (profileErrors.length > 0) {
                highlightMissingFields();
                showError(profileErrors[0]);
                return;
            }
            btnNext.disabled = true;
            btnNext.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span translate="no">Enregistrement...</span>';
            const saved = await saveProfileFields();
            btnNext.disabled = false;
            btnNext.innerHTML = '<span translate="no">Continuer</span><i class="fas fa-arrow-right"></i>';
            if (!saved) {
                return;
            }
            goToStep(2);
        } else if (currentStep === 2) {
            // Validate at least one category selected
            if (Object.keys(selectedCategories).length === 0) {
                showError('Veuillez sélectionner au moins une catégorie.');
                return;
            }
            goToStep(3);
            renderSubcategoriesStep();
        } else if (currentStep === 3) {
            // Validate at least one subcategory selected
            let hasServices = false;
            for (const services of Object.values(selectedCategories)) {
                if (services.length > 0) {
                    hasServices = true;
                    break;
                }
            }
            if (!hasServices) {
                showError('Veuillez sélectionner au moins un service.');
                return;
            }
            if (skipUnavailablePlans()) {
                window.skipSubscription();
            } else {
                goToStep(4);
            }
        } else if (currentStep === 4) {
            goToStep(5);
            renderSummary();
        }
    }
    
    function prevStep() {
        if (currentStep > 1) {
            goToStep(currentStep === 5 && skipUnavailablePlans() ? 3 : currentStep - 1);
        }
    }
    
    // Save profile fields to server (async, non-blocking)
    async function saveProfileFields() {
        const profile = collectProfileData();
        const formData = new FormData();
        formData.append('name', profile.name);
        formData.append('phone', profile.phone);
        formData.append('city', profile.city);
        formData.append('country', profile.country);
        formData.append('postal_code', profile.postal_code);
        formData.append('address', profile.address);

        if (providerAvatarInput?.files?.length) {
            formData.append('avatar', providerAvatarInput.files[0]);
        }

        try {
            const response = await fetch('{{ route("service-provider.update-profile-fields") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: formData
            });

            const data = await response.json().catch(() => ({}));
            if (!response.ok || data.success === false) {
                showError(data.message || 'Impossible d’enregistrer votre profil. Veuillez réessayer.');
                return false;
            }

            if (providerAvatarInput?.files?.length) {
                providerUserHasAvatar = true;
                providerAvatarPicker?.classList.remove('is-missing');
            }

            return true;
        } catch (e) {
            console.warn('Profile save in background failed:', e);
            showError('Erreur de connexion pendant l’enregistrement du profil.');
            return false;
        }
    }
    
    function goToStep(step) {
        currentStep = step;
        const guided = modal.dataset.startAt === 'categories';
        if (guided) {
            const label = stepsIndicator.querySelector(`[data-step="${step}"] .step-label`).textContent;
            subtitle.textContent = step === 1 ? 'Modifier mon profil' : 'Étape 3 sur 3 · Services · ' + label;
            modal.querySelector('.provider-modal-body').scrollTop = 0;
        }
        
        // Update step indicators
        document.querySelectorAll('#providerSteps .provider-step').forEach(el => {
            const stepNum = parseInt(el.dataset.step);
            el.classList.remove('active', 'completed');
            if (stepNum < step) el.classList.add('completed');
            if (stepNum === step) el.classList.add('active');
        });
        
        // Show/hide content
        step0Content.classList.toggle('active', step === 1);
        step1Content.classList.toggle('active', step === 2);
        step2Content.classList.toggle('active', step === 3);
        step3Content.classList.toggle('active', step === 4);
        step4Content.classList.toggle('active', step === 5);
        
        // Show/hide buttons
        const hasBack = step > (guided ? 2 : 1);
        btnPrev.style.display = hasBack ? 'inline-flex' : 'none';
        modal.querySelector('.provider-modal-footer').classList.toggle('has-back', hasBack);
        btnNext.style.display = step < totalSteps ? 'inline-flex' : 'none';
        btnSubmit.style.display = step === totalSteps ? 'inline-flex' : 'none';
        
        hideError();
    }
    
    // Expose goToStep globally for recap edit buttons
    window.goToStep = goToStep;
    
    async function submitProvider() {
        hideError();
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span translate="no">Enregistrement...</span>';
        
        // Build services array
        const services = [];
        for (const [categoryName, categoryServices] of Object.entries(selectedCategories)) {
            categoryServices.forEach(service => {
                services.push({
                    main_category: categoryName,
                    subcategory: service.subcategory,
                    experience_years: service.experience_years || 0,
                    description: service.description || ''
                });
            });
        }
        
        const bodyData = { services, enforce_profile_completion: true };
        if (selectedPlan) {
            bodyData.plan = selectedPlan;
        }
        
        try {
            const response = await fetch('{{ route("service-provider.register") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify(bodyData)
            });
            
            const data = await response.json();
            
            if (data.success) {
                // Si paiement Stripe requis, rediriger vers la page de paiement
                if (data.requires_payment && data.checkout_url) {
                    btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span translate="no">Redirection vers le paiement...</span>';
                    window.location.href = data.checkout_url;
                    return;
                }
                showSuccessStep(data);
            } else if (data.is_service_provider) {
                showSuccessStep(data);
                showError(data.message);
            } else {
                showError(data.message || 'Une erreur est survenue.');
                if (data.redirect) {
                    setTimeout(() => {
                        window.location.href = data.redirect;
                    }, 1200);
                }
            }
        } catch (error) {
            console.error('Error:', error);
            showError('Une erreur est survenue. Veuillez réessayer.');
        }
        
        btnSubmit.disabled = false;
        btnSubmit.innerHTML = '<i class="fas fa-check"></i><span translate="no">Confirmer</span>';
    }
    
    // Sélection du plan d'abonnement
    window.selectPlan = function(plan) {
        selectedPlan = plan;
        document.querySelectorAll('#step3Content .plan-card').forEach(c => c.classList.remove('selected'));
        if (plan) {
            const card = document.querySelector(`#step3Content [data-plan="${plan}"]`);
            if (card) card.classList.add('selected');
        }
        hideError();
    };

    // Continuer sans abonnement — avancer directement à l'étape suivante
    window.skipSubscription = function() {
        selectedPlan = null;
        document.querySelectorAll('#step3Content .plan-card').forEach(c => c.classList.remove('selected'));
        hideError();
        goToStep(5);
        renderSummary();
    };
    
    function showSuccessStep(result) {
        // La confirmation peut arriver après la fermeture de la fenêtre.
        if (!modal.classList.contains('show')) {
            window.location.reload();
            return;
        }

        // Cacher toutes les étapes et indicateurs
        document.querySelectorAll('.provider-step-content').forEach(c => c.classList.remove('active'));
        stepsIndicator.style.display = 'none';
        if (modal.dataset.startAt === 'categories') {
            subtitle.textContent = 'Profil prestataire activé';
            modal.querySelector('.provider-modal-body').scrollTop = 0;
        }
        
        // Cacher les boutons de navigation
        btnPrev.style.display = 'none';
        btnNext.style.display = 'none';
        btnSubmit.style.display = 'none';
        
        // Cacher le bouton Annuler
        const cancelBtn = modal.querySelector('.modal-footer .btn-outline-secondary');
        if (cancelBtn) cancelBtn.style.display = 'none';
        
        let successDiv = document.getElementById('providerSuccessStep');
        if (!successDiv) {
            successDiv = document.createElement('div');
            successDiv.id = 'providerSuccessStep';
            successDiv.className = 'provider-step-content active';
            
            let subscriptionInfo = '';
            if (result.has_subscription) {
                const planLabel = getProviderPlanLabel(result.plan);
                subscriptionInfo = `
                    <div style="background: linear-gradient(135deg, rgba(16,185,129,0.08), rgba(5,150,105,0.08)); border: 1px solid rgba(16,185,129,0.2); border-radius: 12px; padding: 14px; margin-bottom: 1.5rem; text-align: center;">
                        <i class="fas fa-crown" style="color: #059669; margin-right: 6px;"></i>
                        <strong style="color: #166534;">Abonnement ${planLabel} activé !</strong>
                    </div>
                `;
            }
            
            successDiv.innerHTML = `
                <div style="text-align: center; padding: 1rem 0;">
                    <div style="width: 80px; height: 80px; background: linear-gradient(135deg, #10b981, #059669); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem; animation: scaleIn 0.5s ease;">
                        <i class="fas fa-check" style="color: white; font-size: 2rem;"></i>
                    </div>
                    <h5 style="color: #1f2937; font-weight: 700; margin-bottom: 0.5rem;">Félicitations ! 🎉</h5>
                    <p style="color: #6b7280; margin-bottom: 1.5rem;">Votre profil prestataire est maintenant actif.</p>
                    @if(!auth()->user()->isServiceProvider() && !auth()->user()->isProfessionnel())
                        <p>Vous exercez en tant qu’auto-entrepreneur ou en société ? Indiquez votre statut professionnel.</p>
                        <a class="btn btn-primary mb-3" href="{{ route('pro.account-status') }}">Choisir mon statut professionnel</a>
                    @endif
                    
                    ${subscriptionInfo}
                    
                    <div style="display: flex; gap: 0.75rem; justify-content: center; flex-wrap: wrap;">
                        <a href="{{ route('service-provider.mes-services') }}" class="btn btn-success" style="border-radius: 10px; padding: 0.625rem 1.25rem; background: linear-gradient(135deg, #10b981, #059669); border: none;">
                            <i class="fas fa-briefcase me-1"></i> Voir mes services
                        </a>
                        <a href="{{ route('feed') }}" class="btn btn-outline-secondary" style="border-radius: 10px; padding: 0.625rem 1.25rem;">
                            <i class="fas fa-home"></i> Retour au feed
                        </a>
                    </div>
                </div>
            `;
            modal.querySelector('.provider-modal-body').appendChild(successDiv);
        } else {
            successDiv.classList.add('active');
        }
    }
    
    // Aller à la vérification
    window.providerGoToVerification = function() {
        bootstrap.Modal.getInstance(modal).hide();
        window.location.href = '{{ route("verification.index") }}';
    };
    
    function showError(message) {
        errorText.textContent = message;
        errorMessage.style.display = 'flex';
    }
    
    function hideError() {
        errorMessage.style.display = 'none';
    }
    
    // Reset state when modal closes
    modal.addEventListener('hidden.bs.modal', function() {
        if (document.getElementById('providerSuccessStep')) {
            window.location.reload();
            return;
        }

        currentStep = 1;
        selectedCategories = {};
        selectedPlan = null;
        hideError();
        
        // Restore step indicators
        categoryRequest?.abort();
        delete modal.dataset.startAt;
        subtitle.textContent = defaultSubtitle;
        stepsIndicator.style.display = 'flex';
        
        // Restore cancel button
        const cancelBtn = modal.querySelector('.modal-footer .btn-outline-secondary');
        if (cancelBtn) cancelBtn.style.display = '';
        
        // Reset plan selection UI
        document.querySelectorAll('#step3Content .plan-card').forEach(c => c.classList.remove('selected'));
        
        // Reset profile field styles
        ['providerProfileName', 'providerProfilePhone', 'providerProfileCity', 'providerProfileCountry'].forEach(id => {
            const el = document.getElementById(id);
            if (el) { el.style.borderColor = ''; el.style.boxShadow = ''; }
        });
        providerAvatarPicker?.classList.remove('is-missing');
        
        goToStep(1);
    });
})();
</script>

<style>
/* Success Toast */
.provider-success-toast {
    position: fixed;
    top: 80px;
    right: 20px;
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
    padding: 16px 24px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 600;
    box-shadow: 0 10px 25px rgba(16, 185, 129, 0.3);
    z-index: 9999;
    transform: translateX(120%);
    transition: transform 0.3s ease;
}

.provider-success-toast.show {
    transform: translateX(0);
}

.provider-success-toast i {
    font-size: 1.3rem;
}

@keyframes scaleIn {
    from { transform: scale(0); opacity: 0; }
    to { transform: scale(1); opacity: 1; }
}
</style>
