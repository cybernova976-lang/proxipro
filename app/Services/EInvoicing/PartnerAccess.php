<?php

namespace App\Services\EInvoicing;

use App\Models\PublisherWorkspace;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Models\VerificationWorkspace;
use App\Services\DocumentAccess;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PartnerAccess
{
    private const ATTEMPT = 'superpdp.authorize';

    public static function callback(): string
    {
        return rtrim(config('app.url'), '/').route('pro.einvoices.partner.callback', [], false);
    }

    public static function configured(): bool
    {
        foreach (['client_id', 'secret'] as $key) {
            $value = config('einvoicing.partner.'.$key);
            if (! is_string($value) || blank($value) || preg_match('/\s/', $value)
                || $value === config('einvoicing.sandbox.'.$key)) {
                return false;
            }
        }

        return true;
    }

    /** The publisher entry can only resolve to the fresh account created by the private invitation. */
    public static function pilotIds(): array
    {
        $managed = DB::table('einvoice_admissions')->pluck('user_id')->map(fn ($id) => (string) $id)->all();

        return array_values(array_unique(array_merge(self::staticIds(), $managed)));
    }

    public static function staticIds(): array
    {
        $selection = config('einvoicing.partner.pilot_ids', []);
        $ids = [];
        $reservations = [];
        foreach ($selection as $entry) {
            if (is_string($entry) && preg_match('/^(?:verify:)?([1-9][0-9]*)$/D', $entry, $matches)
                && (string) (int) $matches[1] === $matches[1]) {
                $ids[] = $matches[1];
            }
            if (is_string($entry) && str_starts_with($entry, 'verify-space:') && Str::isUuid(substr($entry, 13))) {
                $reservations[] = substr($entry, 13);
            }
        }
        if (in_array('publisher', $selection, true) && ($siret = PublisherWorkspace::registeredSiret())) {
            $id = PublisherWorkspace::where('siret', $siret)->whereNotNull('activated_at')->value('user_id');
            if ($id) {
                $ids[] = (string) $id;
            }
        }

        if ($reservations) {
            foreach (VerificationWorkspace::whereIn('id', $reservations)->whereNotNull('activated_at')
                ->whereNotNull('user_id')->pluck('user_id') as $id) {
                $ids[] = (string) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    public static function publisher(User $user): ?PublisherWorkspace
    {
        return $user->exists ? PublisherWorkspace::where('user_id', $user->id)->first() : null;
    }

    public static function privatePilot(User $user): ?VerificationWorkspace
    {
        return $user->exists ? VerificationWorkspace::where('user_id', $user->id)->first() : null;
    }

    public static function enabled(User $user): bool
    {
        if (! $user->exists || $user->id <= 0 || ! $user->is_active || ! $user->email_verified_at
            || $user->isAdmin() || ! self::configured()) {
            return false;
        }
        $selection = config('einvoicing.partner.pilot_ids', []);
        $numbered = in_array((string) $user->id, $selection, true);
        $publisher = in_array('publisher', $selection, true);
        $review = in_array('verify:'.$user->id, $selection, true);
        $private = self::privatePilot($user);
        $space = self::publisher($user);
        // A verification reservation can never be promoted by adding a numeric user ID.
        $selected = match (true) {
            $private !== null => ! $space && in_array($private->selection(), $selection, true) && $private->matches($user),
            $space !== null => $publisher && $space->matches($user),
            default => $numbered || $review || PilotAdmission::matches($user, PilotAdmission::current($user)),
        };

        return $selected && PilotTrial::permits($user, 'connect')
            && (str_starts_with(self::callback(), 'https://') || app()->environment('testing'))
            && self::lastDecision($user)?->decision !== 'pause';
    }

    /** Existing private connections require a new, explicit opt-in. No grant is inherited. */
    public static function privateConsent(User $user): ?string
    {
        if (config('einvoicing.controlled') !== true || (! self::privatePilot($user) && ! self::publisher($user))) {
            return null;
        }
        $link = self::link($user);

        return $link?->controlled_ref && self::verified($user, $link) ? $link->controlled_ref : null;
    }

    public function consent(User $user, int $connection, bool $enable): void
    {
        $this->exclusive($user, function () use ($user, $connection, $enable) {
            DB::transaction(function () use ($user, $connection, $enable) {
                $owner = User::lockForUpdate()->findOrFail($user->id);
                $link = self::link($owner);
                if (! $link || $link->id !== $connection || ! (self::publisher($owner) || self::privatePilot($owner))
                    || (bool) $link->controlled_ref === $enable || ($enable && (config('einvoicing.controlled') !== true
                        || ! self::verified($owner, $link) || DocumentAccess::for($owner)['readonly']))) {
                    throw new DomainException('Vérifiez la connexion et les droits de cet espace privé.');
                }
                PartnerGrants::close($owner, $link);
                $link->update(['controlled_ref' => $enable ? (string) Str::uuid() : null]);
                if ($enable) {
                    InvoiceAlerts::admin('connect', 'private');
                }
            });
        });
    }

    /** Verification is a separate stage, even when other companies already have live traffic. */
    public static function verificationOnly(User $user): bool
    {
        $selection = config('einvoicing.partner.pilot_ids', []);

        if (self::privateConsent($user)) {
            return false;
        }
        if (self::privatePilot($user) || in_array('verify:'.$user->id, $selection, true)) {
            return true;
        }
        if (in_array((string) $user->id, $selection, true)) {
            return false;
        }

        return self::publisher($user) !== null || ! PilotAdmission::eligible($user);
    }

    public static function lastDecision(User $user): ?object
    {
        return DB::table('einvoice_pilot_decisions')->where('user_id', $user->id)->latest('id')->first();
    }

    /** The admin can restrict the server allowlist, never expand it or enable a feature. */
    public function changePilot(User $actor, User $user, string $decision, int $previous): void
    {
        if (! $actor->isPrincipalAdmin() || ! in_array((string) $user->id, self::pilotIds(), true)) {
            throw new DomainException('Compte absent de la sélection du pilote.');
        }
        $change = function () use ($user, $actor, $decision, $previous) {
            DB::transaction(function () use ($user, $actor, $decision, $previous) {
                User::lockForUpdate()->findOrFail($user->id);
                $last = self::lastDecision($user);
                $allowed = $last?->decision === 'pause' ? 'resume' : 'pause';
                if ($decision !== $allowed || $previous !== (int) ($last?->id ?? 0)) {
                    throw new DomainException('Le statut a changé. Vérifiez le dernier état avant de poursuivre.');
                }
                DB::table('einvoice_pilot_decisions')->insert([
                    'user_id' => $user->id, 'actor_id' => $actor->id, 'decision' => $decision, 'created_at' => now(),
                ]);
                if ($decision === 'pause') {
                    if ($link = self::link($user)) {
                        PartnerGrants::close($actor, $link);
                    }
                }
            });
        };
        // A stop must not wait behind a slow partner request. Resume still requires an idle connection.
        if ($decision === 'pause') {
            $change();
        } else {
            $this->exclusive($user, $change);
        }
    }

    public function setAutomatic(User $user, bool $active, ?int $grant = null): void
    {
        $this->exclusive($user, function () use ($user, $active, $grant) {
            DB::transaction(function () use ($user, $active, $grant) {
                $owner = User::lockForUpdate()->findOrFail($user->id);
                $link = self::link($owner);
                abort_unless($link && (! $active || PartnerGrants::allows($owner, $link, 'automatic')), 403);
                abort_if($active && OperationApproval::enforced() && PartnerGrants::latest($link)->id != $grant, 403);
                $link->update(['auto_sync' => $active, 'auto_grant_id' => $active ? PartnerGrants::latest($link)->id : null]);
            });
        });
    }

    public static function siren(User $user): ?string
    {
        $siret = preg_replace('/\s+/', '', (string) $user->siret);

        return $user->isProfessionnel() && strlen($siret) === 14 ? Cii::siren($siret) : null;
    }

    public static function link(User $user): ?Link
    {
        return Link::where('user_id', $user->id)->first();
    }

    public static function verified(User $user, ?Link $link): bool
    {
        return $link?->verified() && (int) $link->user_id === (int) $user->id && self::enabled($user)
            && $link->siren === self::siren($user) && $link->client_id === config('einvoicing.partner.client_id');
    }

    public static function ready(User $user, ?Link $link): bool
    {
        return ! self::verificationOnly($user) && self::verified($user, $link);
    }

    private function eligible(User $user): string
    {
        if (! self::enabled($user) || ! ($siren = self::siren($user)) || DocumentAccess::for($user)['readonly']) {
            throw new DomainException('Connexion indisponible. Vérifiez votre accès professionnel et le SIRET de votre entreprise.');
        }

        return $siren;
    }

    /** Serialize token rotation, revocation and deposits across all web replicas. */
    public function exclusive(User $user, callable $work): mixed
    {
        $lock = Cache::store('database')->lock('superpdp:company:'.$user->id, 180);
        if (! $lock->get()) {
            throw new DomainException('Une vérification est déjà en cours. Actualisez dans quelques instants.');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /** A new connection is required to request reception. It never inherits the previous grant. */
    public static function canRequestReception(User $user): bool
    {
        if (config('einvoicing.controlled') === true && (self::privatePilot($user) || self::publisher($user))) {
            return self::enabled($user) && ! self::link($user) && config('einvoicing.partner.receive') === true
                && PilotTrial::permits($user, 'receive');
        }
        if (self::privatePilot($user) || ! PilotTrial::permits($user, 'receive')) {
            return false;
        }
        if (! self::verificationOnly($user)) {
            return ! self::publisher($user) || config('einvoicing.partner.receive') === true;
        }
        $admission = PilotAdmission::current($user);

        $first = config('einvoicing.controlled') && $admission && PartnerCommerce::access($user)['included']
            && in_array(PartnerOnboarding::current($user)?->goal, ['receive', 'both'], true);
        return config('einvoicing.partner.receive') === true && ($admission?->connection_id || $first)
            && ! in_array((string) $user->id, self::staticIds(), true)
            && ! self::publisher($user) && PilotAdmission::matches($user, $admission) && ! self::link($user);
    }

    public function authorize(Request $request, bool $reception): string
    {
        return $this->exclusive($request->user(), fn () => $this->begin($request, $reception));
    }

    private function begin(Request $request, bool $reception): string
    {
        $user = $request->user();
        $siren = $this->eligible($user);
        if ($reception && ! self::canRequestReception($user)) {
            throw new DomainException('La réception du pilote est fermée. Revenez à la vérification de l’entreprise.');
        }
        if (self::link($user)) {
            throw new DomainException('Une entreprise est déjà associée à votre compte.');
        }
        if (PartnerOnboarding::current($user)?->stage === 'started' && ! $request->boolean('restart')) {
            throw new DomainException('Une connexion est déjà en cours. Terminez-la ou choisissez de la reprendre.');
        }
        $operation = ['connect', ['Réception demandée' => $reception ? 'Oui' : 'Non', 'Accès' => 'Lecture, envoi et gestion de l’annuaire. Aucune inscription automatique.']];

        return OperationApproval::execute($user, null, $operation, function (?int $approval) use ($user, $siren, $request, $reception) {
            $trial = PilotTrial::find($user);
            $state = Str::random(64);
            PilotTrial::reserve($user, 'connect', $state);
            $verifier = Str::random(80);
            $client = config('einvoicing.partner.client_id');
            $previous = $request->session()->get(self::ATTEMPT);
            $request->session()->put(self::ATTEMPT, [
                'previous' => ($previous['user'] ?? null) === $user->id ? $previous['digest'] : null,
                'trial' => $trial?->revision, 'approval' => $approval,
                'attempt' => PartnerOnboarding::save($user, 'started'),
                'user' => $user->id, 'siren' => $siren, 'client' => $client, 'reception' => $reception,
                'digest' => hash('sha256', $state), 'verifier' => $verifier, 'until' => now()->addMinutes(PartnerOnboarding::MINUTES)->timestamp,
            ]);

            return PartnerApi::HOST.'/oauth2/authorize?'.http_build_query([
                'client_id' => $client, 'response_type' => 'code', 'state' => $state, 'redirect_uri' => self::callback(),
                'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
                'code_challenge_method' => 'S256', 'superpdp_company_number' => $siren,
                'superpdp_company_number_scheme' => 'fr_siren', 'superpdp_send_and_receive' => $reception ? 'any' : 'send',
            ], '', '&', PHP_QUERY_RFC3986);
        });
    }

    public function complete(Request $request): Link
    {
        $user = $request->user();
        $attempt = $request->session()->get(self::ATTEMPT);
        $state = $request->query('state');
        if (isset($attempt['previous']) && is_string($state) && hash_equals($attempt['previous'], hash('sha256', $state))) {
            throw new DomainException('Ce retour correspond à un ancien onglet. Terminez dans la fenêtre ouverte en dernier.');
        }
        $request->session()->forget(self::ATTEMPT);
        $cancelled = $request->has('error');
        $stage = $cancelled ? 'cancelled' : 'interrupted';
        if ($attempt && $attempt['until'] <= now()->timestamp) {
            $stage = 'expired';
        }
        $claimed = $attempt && $attempt['user'] === $user->id
            && PartnerOnboarding::consume($user, $attempt['attempt'] ?? null, $stage);
        if (! $claimed || ! is_string($state) || ! hash_equals($attempt['digest'], hash('sha256', $state))
            || $attempt['user'] !== $user->id || $attempt['until'] <= now()->timestamp
            || $attempt['client'] !== config('einvoicing.partner.client_id')
            || $attempt['siren'] !== $this->eligible($user) || ($attempt['reception'] && ! self::canRequestReception($user))
            || ! Cache::store('database')->add('superpdp:used:'.$attempt['digest'], true, 960)) {
            throw new DomainException('Ce lien a expiré ou votre compte a changé. Relancez la connexion depuis Prokejem.');
        }
        $code = $request->query('code');
        if ($request->has('error') || ! is_string($code) || blank($code) || strlen($code) > 4096) {
            throw new DomainException('Connexion annulée ou refusée. Votre entreprise n’a pas été reliée.');
        }

        return $this->exclusive($user, function () use ($user, $attempt, $code) {
            $this->eligible($user);
            if (($attempt['trial'] ?? null) !== PilotTrial::find($user)?->revision) {
                throw new DomainException('Les conditions du pilote ont changé. Reprenez la connexion.');
            }
            if (self::link($user)) {
                throw new DomainException('Une entreprise est déjà associée à votre compte.');
            }
            return OperationApproval::complete($user, $attempt, function () use ($user, $attempt, $code) {
                $link = new Link(['user_id' => $user->id, 'client_id' => $attempt['client'],
                    'siren' => $attempt['siren'], 'request_reception' => $attempt['reception']]);
                $this->rotate($link, ['grant_type' => 'authorization_code', 'code' => $code,
                    'code_verifier' => $attempt['verifier'], 'redirect_uri' => self::callback()]);
                PartnerOnboarding::save($user, 'check_failed');
                $this->verify($link, true);
                PartnerOnboarding::save($user, 'linked');

                return $link;
            });
        });
    }

    private function rotate(Link $link, #[\SensitiveParameter] array $params): void
    {
        $response = PartnerApi::oauth('token', $params);
        if ($link->exists && $response->json('error') === 'invalid_grant') {
            $link->update(['disabled_at' => now()]);
            throw new DomainException('Autorisation expirée. Déconnectez puis reconnectez votre entreprise.');
        }
        $data = PartnerApi::data($response);
        foreach (['refresh_token', 'access_token'] as $key) {
            if (! is_string($data[$key] ?? null) || blank($data[$key]) || preg_match('/\s/', $data[$key])) {
                throw new DomainException('Autorisation SUPER PDP incomplète. Relancez la connexion.');
            }
        }
        if (! is_numeric($data['expires_in'] ?? null) || $data['expires_in'] <= 60
            || strtolower($data['token_type'] ?? 'bearer') !== 'bearer') {
            throw new DomainException('Durée ou type d’autorisation invalide.');
        }
        // Persist the rotated pair before the next request, even if a subsequent check times out.
        $link->tokens = ['access' => $data['access_token'], 'refresh' => $data['refresh_token']];
        $link->expires_at = now()->addSeconds(min(86400, (int) $data['expires_in']));
        $link->save();
    }

    public function inspect(User $user): Link
    {
        return $this->session($user, ['inspect']);
    }

    public function operate(User $user, string $scope, array $operation, callable $work): mixed
    {
        return $this->session($user, $operation, $scope, $work);
    }

    private function session(User $user, array $operation, string $scope = '', ?callable $work = null): mixed
    {
        return $this->exclusive($user, function () use ($user, $operation, $scope, $work) {
            if ($work && self::verificationOnly($user)) {
                throw new DomainException('Seules l’identité, l’entreprise et ses adresses peuvent être vérifiées à cette étape.');
            }
            $link = self::link($user);
            if (! $link || $link->disabled_at || $link->client_id !== config('einvoicing.partner.client_id')
                || $link->siren !== $this->eligible($user)) {
                throw new DomainException('Reconnectez l’entreprise de votre profil avant de poursuivre.');
            }
            if ($work && ! PartnerGrants::allows($user, $link, $scope)) {
                throw new DomainException('Cette opération est fermée pour votre entreprise. Consultez votre accès à SUPER PDP.');
            }
            $call = function () use ($user, $link, $work, $scope) {
                if ($link->expires_at->lte(now()->addMinute())) {
                    $this->rotate($link, ['grant_type' => 'refresh_token', 'refresh_token' => $link->tokens['refresh']]);
                }
                if (! $work) {
                    PartnerOnboarding::save($user, 'check_failed');
                }
                $api = $this->verify($link, ! $work, $company);
                if ($api && $scope === 'automatic' && OperationApproval::enforced() && PartnerGrants::allows($user, $link, 'receive')) {
                    $addresses = PartnerDirectory::reception($api, $link);
                    $link->update(['addresses' => $addresses]);
                    if (! in_array('active', $addresses, true)) {
                        $link->update(['auto_sync' => false, 'auto_grant_id' => null]);
                        throw new DomainException('Adresse de réception inactive. Vérifiez la connexion avant de reprendre.');
                    }
                }
                if (! $work) {
                    PartnerOnboarding::save($user, 'linked');
                    return $link;
                }
                if (! $api || ! PartnerGrants::allows($user, $link, $scope)) {
                    throw new DomainException('SUPER PDP doit confirmer votre identité et votre entreprise avant cette opération.');
                }

                if (OperationApproval::enforced() && $scope === 'automatic'
                    && ! RecurringExchange::polling($user->fresh(), $link->fresh())) {
                    throw new DomainException('La relève a été suspendue.');
                }

                return $work($api, $link, $company);
            };

            if (OperationApproval::enforced() && ($scope === 'automatic' || isset($operation['task']))) {
                return OperationApproval::recurring($user, $link, $operation, $call);
            }

            return OperationApproval::execute($user, $link, $operation, $call);
        });
    }

    private function verify(Link $link, bool $checkReception, ?array &$company = null): ?PendingRequest
    {
        $api = PartnerApi::session($link->tokens['access']);
        // companies/me can return 403 as long as the user's authority is being reviewed.
        $response = (clone $api)->get('oauth2_sessions/me');
        if ($response->unauthorized() || $response->forbidden()) {
            $link->update(['disabled_at' => now(), 'addresses' => null]);
        }
        $session = PartnerApi::data($response);
        if (($session['client_id'] ?? null) !== $link->client_id) {
            $this->reject($link);
        }
        $status = static fn ($value) => is_string($value) && isset(Link::LABELS[$value]) ? $value : 'not_verified';
        $link->identity_status = $status($session['user_identity_verification_status'] ?? null);
        $link->company_status = $status($session['company_verification_status'] ?? null);
        $link->checked_at = now();
        if ($link->company_status !== 'verified' || $link->identity_status !== 'verified') {
            $link->addresses = null;
            $link->save();

            return null;
        }
        $company = PartnerApi::data((clone $api)->get('companies/me'));
        if (($company['env'] ?? null) !== 'production' || ($company['number_scheme'] ?? null) !== 'fr_siren'
            || ($company['number'] ?? null) !== $link->siren || ! is_int($company['id'] ?? null) || $company['id'] <= 0
            || ($link->company_id && $link->company_id !== $company['id'])) {
            $this->reject($link);
        }
        try {
            $link->update(['verified_siren' => $link->siren, 'company_id' => $company['id'],
                'company_name' => (string) ($company['formal_name'] ?? '')]);
        } catch (UniqueConstraintViolationException) {
            $this->reject($link);
        }

        if ($checkReception) {
            $link->update(['addresses' => null]);
            $link->update(['addresses' => PartnerDirectory::reception($api, $link)]);
            $user = User::find($link->user_id);
            if (config('einvoicing.controlled') && $user && $link->verified()
                && PilotAdmission::matches($user, PilotAdmission::current($user)) && ! PilotAdmission::eligible($user)) {
                InvoiceAlerts::admin('connect', 'verified', key: 'verified-'.$link->id);
            }
        }

        return $api;
    }

    private function reject(Link $link): never
    {
        $link->refresh()->update(['disabled_at' => now(), 'addresses' => null]);
        throw new DomainException('Association bloquée. Vérifiez le compte SUPER PDP, le SIREN et l’entreprise déjà associée.');
    }

    public function revoke(User $user): void
    {
        $this->exclusive($user, function () use ($user) {
            $link = self::link($user);
            if (! $link) {
                return;
            }
            if (! $link->disabled_at) {
                PartnerGrants::close($user, $link);
            }
            // Stop local use immediately. Keep the encrypted grant only to allow a failed revocation to be retried.
            $link->update(['disabled_at' => now(), 'addresses' => null]);
            OperationApproval::execute($user, $link, ['revoke'], function () use ($link, $user) {
                if ($link->client_id !== config('einvoicing.partner.client_id') || blank(config('einvoicing.partner.secret'))
                    || ! PartnerApi::oauth('revoke', ['token' => $link->tokens['refresh'], 'token_type_hint' => 'refresh_token'])->successful()) {
                    throw new DomainException('Accès suspendu dans Prokejem. Réessayez la révocation ou contactez le support.');
                }
                $link->delete();
                PartnerOnboarding::clear($user);
            });
        });
    }
}
