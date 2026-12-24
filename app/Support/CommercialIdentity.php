<?php

namespace App\Support;

use App\Models\ProInvoice;
use App\Models\ProQuote;
use App\Models\RegulatoryEvent;
use App\Models\ToolDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Shared by the public generators, Pro drafts and the two PDF templates. */
final class CommercialIdentity
{
    public const FORMS = ['EI' => 'Entrepreneur individuel (EI)', 'micro' => 'Micro-entrepreneur (EI)',
        'EURL' => 'EURL', 'SARL' => 'SARL', 'SASU' => 'SASU', 'SAS' => 'SAS', 'SA' => 'SA', 'SCI' => 'SCI',
        'association' => 'Association', 'other' => 'Autre forme'];
    public const COMPANIES = ['EURL', 'SARL', 'SASU', 'SAS', 'SA', 'SCI'];
    public const TERRITORIES = ['france' => 'France métropolitaine', 'guadeloupe' => 'Guadeloupe', 'guyane' => 'Guyane',
        'reunion' => 'La Réunion', 'martinique' => 'Martinique', 'mayotte' => 'Mayotte', 'other' => 'Autre pays ou territoire'];
    public const REGIMES = ['standard' => 'TVA facturée', 'franchise' => 'Franchise en base',
        'reverse' => 'Autoliquidation', 'eu' => 'Livraison intracommunautaire exonérée',
        'local' => 'Opération locale sans TVA', 'exempt' => 'Autre exonération'];
    public const REASONS = ['local' => 'TVA non applicable, article 294, 1 du CGI',
        'franchise' => 'TVA non applicable, art. 293 B du CGI', 'reverse' => 'Autoliquidation',
        'eu' => 'Exonération de TVA, article 262 ter I du CGI'];
    public const RATES = ['france' => 20, 'martinique' => 8.5, 'reunion' => 8.5, 'guadeloupe' => 8.5,
        'mayotte' => 0, 'guyane' => 0, 'other' => 20];

    /** Suggest only issuer details. Never carry over the customer, operation or sequence. */
    public static function lastSeller(User $user): array
    {
        $tools = ToolDocument::where('user_id', $user->id)->where('is_draft', false)->latest()->first();
        $sources = collect([
            $user->proInvoices()->whereNotNull('seller_snapshot')->latest()->first(['seller_snapshot', 'created_at']),
            $user->proQuotes()->whereNotNull('seller_snapshot')->latest()->first(['seller_snapshot', 'created_at']),
            $tools,
        ])->filter()->sortByDesc('created_at');

        foreach ($sources as $source) {
            $data = $source instanceof ToolDocument ? $source->payload : ($source->seller_snapshot['commercial'] ?? []);
            if (isset($data['legal_form'])) {
                return Arr::only($data, ['seller_name', 'seller_address', 'seller_email', 'seller_phone',
                    'legal_form', 'legal_detail', 'capital', 'register_city', 'siret', 'seller_billing_address', 'tva_number']);
            }
        }

        return [];
    }

    public static function semester(\DateTimeInterface $date): string
    {
        return $date->format('Y').'-S'.((int) $date->format('m') <= 6 ? 1 : 2);
    }

    public static function penaltyFloor(): ?float
    {
        $rate = RegulatoryEvent::effectiveRate(self::semester(today()))?->rate;

        return is_int($rate) && $rate > 0 ? 3 * $rate / 100 : null;
    }

    public static function penaltyRule(): string
    {
        return self::penaltyFloor() === null ? 'prohibited' : 'nullable|required_if:client_type,business|numeric|decimal:0,2|min:0|max:100';
    }

    public static function defaults(?User $user): array
    {
        $territory = match (substr((string) $user?->postal_code, 0, 3)) {
            '976' => 'mayotte', '973' => 'guyane', '974' => 'reunion', '971' => 'guadeloupe', '972' => 'martinique',
            default => match (strtolower((string) $user?->country)) {
                'mayotte', 'yt' => 'mayotte', 'guyane' => 'guyane', 'réunion', 'la réunion' => 'reunion',
                'guadeloupe' => 'guadeloupe', 'martinique' => 'martinique', default => 'france',
            },
        };
        $regime = self::RATES[$territory] === 0 ? 'local'
            : ($user && ! $user->defaultVatRate() ? ($user->business_type === 'auto_entrepreneur' ? 'franchise' : '') : 'standard');

        return [
            'seller_name' => $user?->company_name ?: $user?->name,
            'seller_address' => implode(' ', array_filter([$user?->address, $user?->postal_code, $user?->city, $user?->country])),
            'seller_email' => $user?->email, 'seller_phone' => $user?->phone,
            'legal_form' => $user?->isIndividualBusiness() ? 'EI' : ($user?->business_type === 'auto_entrepreneur' ? 'micro' : ''),
            'siret' => preg_match('/^\d{14}$/', (string) $user?->siret) ? $user->siret : null,
            'tva_number' => $user?->tva_number, 'territory' => $territory, 'vat_regime' => $regime,
            'default_rate' => $regime === 'standard' ? self::RATES[$territory] : 0,
            'vat_exemption_reason' => self::REASONS[$regime] ?? '',
        ];
    }

    public static function rules(): array
    {
        return [
            'seller_name' => 'required|string|max:160', 'seller_address' => 'required|string|max:400',
            'seller_email' => 'nullable|email:rfc|max:254', 'seller_phone' => 'nullable|string|max:30',
            'legal_form' => ['required', Rule::in(array_keys(self::FORMS))],
            'legal_detail' => 'nullable|required_if:legal_form,other|string|max:70',
            'capital' => 'nullable|required_if:legal_form,'.implode(',', self::COMPANIES).'|numeric|decimal:0,2|min:0.01|max:999999999999',
            'register_city' => 'nullable|required_if:legal_form,'.implode(',', self::COMPANIES).'|string|max:100',
            'siret' => ['bail', 'required', 'string', 'regex:/^\d{14}$/D', static function ($attribute, $value, $fail) {
                if (! FrenchRegistration::valid($value)) {
                    $fail('SIRET invalide. Vérifiez les 14 chiffres de votre établissement.');
                }
            }],
            'seller_billing_address' => 'nullable|string|max:400', 'client_billing_address' => 'nullable|string|max:400',
            'client_type' => 'required|in:individual,business',
            'foreign_register' => 'nullable|boolean',
            'client_registration_number' => 'nullable|required_if:client_type,business|string|max:64',
            'client_vat_number' => 'nullable|required_if:vat_regime,reverse,eu|string|max:64',
            'territory' => ['required', Rule::in(array_keys(self::TERRITORIES))],
            'vat_regime' => ['required', Rule::in(array_keys(self::REGIMES))],
            'tva_number' => 'nullable|required_if:vat_regime,standard,eu|string|max:40',
            'vat_debits' => 'nullable|boolean', 'vat_exemption_reason' => 'nullable|string|max:255',
            'previous_number' => 'nullable|integer|min:0|max:99999999',
        ];
    }

    public static function messages(): array
    {
        return [
            'seller_name.required' => 'Indiquez le nom de l’émetteur.',
            'seller_address.required' => 'Ajoutez l’adresse complète de l’émetteur.',
            'legal_form.required' => 'Sélectionnez votre forme juridique.',
            'legal_detail.required_if' => 'Précisez la forme juridique.',
            'capital.required_if' => 'Indiquez le capital social de la société.',
            'register_city.required_if' => 'Indiquez la ville du greffe d’immatriculation au RCS.',
            'siret.required' => 'Renseignez le SIRET de votre établissement.',
            'siret.regex' => 'Le SIRET doit contenir 14 chiffres.',
            'client_registration_number.required_if' => 'Précisez le SIREN, le SIRET ou le registre étranger de votre client professionnel.',
            'client_vat_number.required_if' => 'Ce régime nécessite le numéro de TVA du client.',
            'tva_number.required_if' => 'Précisez votre numéro de TVA pour ce régime.',
            'territory.required' => 'Indiquez le territoire de l’opération.',
            'vat_regime.required' => 'Choisissez un régime de TVA.',
        ];
    }

    /** Called only after field validation, including validation of the line items. */
    public static function problems(array $data, bool $invoice): array
    {
        $errors = [];
        $regime = $data['vat_regime'];
        $local = self::RATES[$data['territory']] === 0;
        $business = $data['client_type'] === 'business';
        $default = (float) ($data['tax_rate'] ?? 0);
        $items = $data['items'];
        $taxable = collect($items)->contains(fn ($line) => (float) ($line['tax_rate'] ?? $default) > 0);
        if (($regime === 'local' && ! $local) || ($local && $regime === 'standard')) {
            $errors['territory'] = 'Vérifiez le territoire de taxation et le régime applicable à cette opération.';
        }
        if ($regime !== 'standard' && ($taxable || $default > 0 || ! empty($data['vat_debits']))) {
            $errors['vat_regime'] = 'Ce régime exige des lignes à 0 % sans option sur les débits.';
        }
        if (in_array($regime, ['eu', 'reverse'], true) && ! $business) {
            $errors['client_type'] = 'Vérifiez le statut professionnel du client pour ce régime.';
        }
        if ($regime === 'eu' && $data['operation_type'] !== 'goods') {
            $errors['operation_type'] = 'La livraison intracommunautaire concerne ici les ventes de biens.';
        }
        if (! isset(self::REASONS[$regime]) && blank($data['vat_exemption_reason'] ?? null)
            && ($regime === 'exempt' || DocumentTotals::hasZeroRate($items, $default))) {
            $errors['vat_exemption_reason'] = 'Précisez la raison de l’exonération pour les lignes à 0 % de TVA.';
        }
        $registration = preg_replace('/\s+/', '', (string) ($data['client_registration_number'] ?? ''));
        if ($business && empty($data['foreign_register']) && ! FrenchRegistration::valid($registration)) {
            $errors['client_registration_number'] = 'SIREN ou SIRET client invalide. Vérifiez les 9 ou 14 chiffres.';
        }
        if ($invoice && ! empty($data['due_date'])) {
            $terms = mb_strtolower(trim((string) ($data['payment_terms'] ?? '')));
            $delay = null;
            if (preg_match('/^(?:(?:paiement|règlement)\s+)?(?:à réception(?: de (?:la )?facture)?|comptant|immédiat)[. !]*$/u', $terms)) {
                $delay = 0;
            } elseif (preg_match('/^(?:(?:paiement|règlement)\s+)?(?:à\s+)?(\d{1,3})\s+jours?(?:\s+(?:nets?|à compter de la date d[’\x27]émission))?[. !]*$/u', $terms, $match)) {
                $delay = (int) $match[1];
            }
            $issued = \Illuminate\Support\Carbon::parse($data['date'] ?? today());
            if ($delay !== null && ! $issued->addDays($delay)->isSameDay($data['due_date'])) {
                $errors['due_date'] = 'L’échéance ne correspond pas aux conditions de paiement. Vérifiez le délai ou choisissez des conditions personnalisées.';
            }
        }
        if ($invoice && $business) {
            $floor = self::penaltyFloor();
            if ($floor === null && filled($data['late_penalty_rate'] ?? null)) {
                $errors['late_penalty_rate'] = 'Le semestre a changé. Rouvrez ce brouillon pour appliquer la formule légale.';
            } elseif ($floor !== null && (float) ($data['late_penalty_rate'] ?? 0) < $floor) {
                $errors['late_penalty_rate'] = 'Indiquez au minimum '.number_format($floor, 2, ',', ' ').' % pour ce client professionnel.';
            }
            $date = \Illuminate\Support\Carbon::parse($data['date'] ?? today());
            if (! empty($data['due_date']) && \Illuminate\Support\Carbon::parse($data['due_date'])->gt($date->addDays(60))) {
                $errors['due_date'] = 'Le générateur accepte le délai ordinaire convenu de 60 jours maximum. Vérifiez les cas dérogatoires séparément.';
            }
        }
        if (DocumentTotals::compute($items, $default)['total'] >= 100000000) {
            $errors['items'] = 'Le montant TTC doit rester inférieur à 100 millions d’euros.';
        }

        return $errors;
    }

    public static function snapshot(array $data): array
    {
        $fields = Arr::only($data, array_keys(self::rules()));
        $fields['reference'] = $data['reference'] ?? null;
        $fields['vat_exemption_reason'] = self::REASONS[$data['vat_regime']] ?? ($data['vat_exemption_reason'] ?? null);

        return [
            'name' => $data['seller_name'], 'address' => $data['seller_address'],
            'email' => $data['seller_email'] ?? '', 'phone' => $data['seller_phone'] ?? '',
            'siret' => $data['siret'], 'tva_number' => $data['tva_number'] ?? '',
            'commercial' => $fields,
        ];
    }

    public static function proDraft(Request $request, array $fields, bool $invoice, ?array $original = null): ?array
    {
        // Older clients may still save a partial draft. Existing identities may never be dropped.
        if (! $request->hasAny(['legal_form', 'seller_name', 'siret', 'vat_regime', 'territory']) && ! isset($original['commercial'])) {
            return $original;
        }
        $rules = self::rules() + ['client_address' => 'required|string|max:255'];
        $rules[$invoice ? 'due_date' : 'valid_until'] = 'required|date|after_or_equal:today';
        $identity = Validator::make($request->all(), $rules, self::messages())->validate();
        $errors = self::problems($identity + $fields, $invoice);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return self::snapshot($identity);
    }

    public static function beforeIssue(ProInvoice|ProQuote $document): void
    {
        $details = $document->seller_snapshot['commercial'] ?? null;
        if (! $details) {
            throw ValidationException::withMessages([
                'siret' => 'Complétez le brouillon avant de l’émettre. Vérifiez l’émetteur, son SIRET, le client et le régime de TVA.',
            ]);
        }
        $invoice = $document instanceof ProInvoice;
        $end = $invoice ? $document->due_date : $document->valid_until;
        if (! $end || $end->lt(today())) {
            throw ValidationException::withMessages(['date' => 'Mettez à jour l’échéance ou la date de validité dans le brouillon.']);
        }
        $current = $document->attributesToArray() + $details;
        $current[$invoice ? 'due_date' : 'valid_until'] = $end->toDateString();
        $current['date'] = today()->toDateString();
        $rules = self::rules() + [
            'client_name' => 'required|string', 'client_address' => 'required|string',
            'subject' => 'required|string', 'operation_type' => 'required|in:services,goods,mixed',
            'items' => 'required|array|min:1', 'items.*.description' => 'required|string',
            'items.*.quantity' => 'required|numeric|gt:0', 'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.tax_rate' => 'nullable|numeric|between:0,100',
            'items.*.discount_percent' => 'nullable|numeric|between:0,100',
        ];
        if ($invoice) {
            $rules += ['service_date' => 'required|date', 'payment_terms' => 'required|string',
                'early_payment_discount' => 'required|string'];
        }
        Validator::make($current, $rules, self::messages())->validate();
        $errors = self::problems($current, $invoice);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
