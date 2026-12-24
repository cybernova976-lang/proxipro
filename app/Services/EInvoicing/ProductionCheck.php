<?php

namespace App\Services\EInvoicing;

use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Only the publisher's identity. Never grant a member access with this token. */
final class ProductionCheck
{
    private function key(): string
    {
        // A rotation or a different publisher invalidates the displayed result.
        return 'superpdp:check:'.hash_hmac('sha256', serialize([
            config('einvoicing.partner.client_id'), config('einvoicing.partner.secret'),
            config('legal.registration_number'), PartnerAccess::callback(),
        ]), config('app.key'));
    }

    public function lastVerifiedAt(): ?CarbonImmutable
    {
        if (! PartnerAccess::configured()) {
            return null;
        }
        $time = Cache::store('database')->get($this->key());

        return is_int($time) ? CarbonImmutable::createFromTimestampUTC($time) : null;
    }

    public function run(): void
    {
        if (! OperationApproval::enforced()) {
            $this->check();
            return;
        }
        $actor = auth()->user();
        if (! $actor?->isPrincipalAdmin()) {
            throw new DomainException('Demandez ce contrôle dans l’administration de Prokejem.');
        }
        OperationApproval::execute($actor, null, ['publisher', [], $this->key()], fn () => $this->check());
    }

    private function check(): void
    {
        $siren = Cii::siren(config('legal.registration_number'));
        if (! $siren || ! PartnerAccess::configured() || ! str_starts_with(PartnerAccess::callback(), 'https://')) {
            throw new DomainException('Vérifiez le SIREN de l’éditeur, les accès de production et le retour HTTPS.');
        }

        $cache = Cache::store('database');
        $key = $this->key();
        $lock = $cache->lock($key.':lock', 45);
        if (! $lock->get()) {
            throw new DomainException('Une vérification est déjà en cours.');
        }
        try {
            $cache->forget($key);
            $step = 'l’authentification de l’application';
            try {
                $auth = PartnerApi::data(PartnerApi::oauth('token', ['grant_type' => 'client_credentials']));
                $token = $auth['access_token'] ?? null;
                if (! is_string($token) || blank($token) || preg_match('/\s/', $token)
                    || strtolower($auth['token_type'] ?? 'bearer') !== 'bearer') {
                    throw new DomainException;
                }
                $step = 'la lecture de l’identité de l’éditeur';
                $company = PartnerApi::data(PartnerApi::session($token)->get('companies/me'));
            } catch (Throwable) {
                // Never log the body, the OAuth response or the Authorization header.
                throw new DomainException('Échec de '.$step.' auprès de SUPER PDP. Vérifiez les accès avant de réessayer.');
            }
            if (($company['env'] ?? null) !== 'production' || ($company['number_scheme'] ?? null) !== 'fr_siren'
                || ($company['number'] ?? null) !== $siren || ! is_int($company['id'] ?? null) || $company['id'] < 1) {
                throw new DomainException('L’environnement ou l’entreprise renvoyée par SUPER PDP ne correspond pas à l’éditeur.');
            }
            if (! $cache->put($key, now()->timestamp, now()->addDay())) {
                throw new DomainException('Impossible d’enregistrer la date du contrôle.');
            }
        } finally {
            $lock->release();
        }
    }
}
