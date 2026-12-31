<?php

namespace App\Services;

/** Snapshot taken under the principal's factor lock, before rotating the device cookie. */
final readonly class PrincipalDeviceCheck
{
    public bool $ipChanged;

    /** @var array<string, string> Ordered causes shared by the challenge and the security notice. */
    private array $challenges;

    public function __construct(
        public ?object $device,
        public array $context,
        public string $ipHash,
        bool $validSource,
        bool $knownBrowser,
    ) {
        $this->ipChanged = $device && ! hash_equals($device->ip_hash, $ipHash);
        $reasons = [];
        if (! $device?->trusted_until) {
            $reasons[$device ? 'untrusted' : 'unknown'] = 'Appareil non reconnu';
        } elseif (now('UTC')->gte($device->trusted_until)) {
            $reasons['expired'] = 'Reconnaissance de l’appareil expirée';
        }
        if (! $validSource) {
            $reasons['source'] = 'Origine de la connexion non confirmée';
        }
        if ($device && $device->browser !== $context['browser']) {
            $reasons['browser'] = 'Navigateur ou système différent';
        } elseif ($this->ipChanged && ! $knownBrowser) {
            $reasons['browser_unknown'] = 'Navigateur ou système non confirmé';
        }
        // On a new address, two unknown countries never count as a match.
        if ($device && ($device->country !== $context['country'] || $this->ipChanged)) {
            if (! $device->country || ! $context['country']) {
                $reasons['location'] = 'Pays non confirmé';
            } elseif ($device->country !== $context['country']) {
                $reasons['country'] = 'Changement de pays';
            }
        }
        $this->challenges = $reasons;
    }

    /** A null result allows smart login only after the separate account risk checks. */
    public function challengeReason(): ?string
    {
        return array_key_first($this->challenges);
    }

    public function alertReasons(): array
    {
        $reasons = array_values($this->challenges);
        if ($this->ipChanged) {
            $reasons[] = 'Adresse IP différente';
        }

        return $reasons;
    }
}
