<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

final class PrincipalPasskeys
{
    private SerializerInterface $serializer;

    private CeremonyStepManagerFactory $ceremonies;

    private string $host;

    public function __construct(string $origin)
    {
        $this->host = parse_url($origin, PHP_URL_HOST);
        $this->serializer = (new WebauthnSerializerFactory(new AttestationStatementSupportManager()))->create();
        $this->ceremonies = new CeremonyStepManagerFactory();
        $this->ceremonies->setAllowedOrigins([$origin], false);
    }

    private function handle(User $owner): string
    {
        return hash_hmac('sha256', 'principal-passkey:'.$owner->getKey(), config('app.key'), true);
    }

    private function creation(User $owner, string $challenge): PublicKeyCredentialCreationOptions
    {
        $exclude = DB::table('principal_passkeys')->where('user_id', $owner->id)->pluck('credential')
            ->map(fn ($data) => new PublicKeyCredentialDescriptor('public-key', $this->read($data)->publicKeyCredentialId))->all();

        return new PublicKeyCredentialCreationOptions(
            new PublicKeyCredentialRpEntity('Prokejem', $this->host),
            new PublicKeyCredentialUserEntity('Administration Prokejem', $this->handle($owner), 'Administration Prokejem'),
            $challenge,
            [new PublicKeyCredentialParameters('public-key', -7), new PublicKeyCredentialParameters('public-key', -257)],
            new AuthenticatorSelectionCriteria(userVerification: 'required', residentKey: 'required'),
            'none', $exclude, 90000
        );
    }

    private function assertion(string $challenge): PublicKeyCredentialRequestOptions
    {
        return new PublicKeyCredentialRequestOptions($challenge, $this->host, [], 'required', 90000);
    }

    public function options(string $challenge, ?User $register = null): string
    {
        return $this->serializer->serialize($register ? $this->creation($register, $challenge) : $this->assertion($challenge), 'json');
    }

    private function read(string $encrypted): CredentialRecord
    {
        return $this->serializer->deserialize(Crypt::decryptString($encrypted), CredentialRecord::class, 'json');
    }

    public static function invalid(): never
    {
        throw ValidationException::withMessages(['credential' => 'Clé non reconnue ou demande expirée. Réessayez ou utilisez votre méthode habituelle.']);
    }

    /** Only the server chooses the relying party, user, challenge, algorithms and UV policy. */
    public function check(User $owner, string $challenge, array $data, ?string $stored): string
    {
        try {
            $credential = $this->serializer->deserialize(json_encode($data, JSON_THROW_ON_ERROR), PublicKeyCredential::class, 'json');
            $response = $credential->response;
            if ($stored === null) {
                if (! $response instanceof AuthenticatorAttestationResponse) {
                    self::invalid();
                }
                $record = (new AuthenticatorAttestationResponseValidator($this->ceremonies->creationCeremony()))
                    ->check($response, $this->creation($owner, $challenge), $this->host);
            } else {
                if (! $response instanceof AuthenticatorAssertionResponse) {
                    self::invalid();
                }
                $record = (new AuthenticatorAssertionResponseValidator($this->ceremonies->requestCeremony()))
                    ->check($this->read($stored), $response, $this->assertion($challenge), $this->host, null);
            }
            if (! hash_equals(rtrim(strtr(base64_encode($credential->rawId), '+/', '-_'), '='), $data['id'])
                || ! hash_equals($record->publicKeyCredentialId, $credential->rawId)
                || ! hash_equals($record->userHandle, $this->handle($owner))) {
                self::invalid();
            }

            return Crypt::encryptString($this->serializer->serialize($record, 'json'));
        } catch (\Throwable) {
            // Do not log authenticator payloads or disclose whether the key belongs to a member.
            self::invalid();
        }
    }
}
