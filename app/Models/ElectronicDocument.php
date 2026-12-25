<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ElectronicDocument extends Model
{
    public const STATES = [
        'auto-on' => 'Déclarations programmées', 'auto-off' => 'Programmation arrêtée',
        'manual' => 'Import personnel', 'expense' => 'Suivi de la dépense modifié',
        'replaced' => 'Ancienne copie · remplacée',
        'prepared' => 'Factur-X prêt', 'incoming' => 'Reçue', 'request' => 'Demande enregistrée',
        'pending' => 'En cours', 'uncertain' => 'Retour à vérifier', 'directory' => 'Adresse vérifiée',
        'validation' => 'Fichier validé', 'matched' => 'Données rapprochées avec SUPER PDP', 'report' => 'Vente remise au partenaire',
        'collection' => 'Encaissement remis au partenaire', 'download' => 'Téléchargement',
        'api:uploaded' => 'Fichier déposé', 'api:validated' => 'Validée', 'api:sent' => 'Transmise',
        'api:invalid' => 'Fichier invalide', 'api:received' => 'Reçue', 'api:rejected' => 'Rejetée',
        'fr:200' => 'Déposée', 'fr:201' => 'Émise', 'fr:202' => 'Reçue', 'fr:203' => 'Mise à disposition',
        'fr:204' => 'Prise en charge', 'fr:205' => 'Approuvée', 'fr:206' => 'Approuvée en partie',
        'fr:207' => 'En litige', 'fr:208' => 'Suspendue', 'fr:209' => 'Complétée', 'fr:210' => 'Refusée',
        'fr:211' => 'Paiement transmis', 'fr:212' => 'Encaissement déclaré', 'fr:213' => 'Rejetée', 'fr:501' => 'Irrecevable',
        'credited' => 'Avoir émis', 'recorded' => 'Règlement enregistré dans Prokejem',
        'api:accepted' => 'Acceptée par la plateforme', 'api:acknowledged' => 'Accusé technique',
        'ppf-error' => 'Retour fiscal à contrôler', 'partial' => 'Règlement partiel',
        'report-pending' => 'Données reçues par SUPER PDP', 'report-error' => 'Déclaration à vérifier',
        'report-sent' => 'Données envoyées à l’administration', 'report-queued' => 'Envoi fiscal prévu',
    ];

    public const ALERTS = ['uncertain', 'ppf-error', 'report-error', 'api:invalid', 'api:rejected', 'fr:207', 'fr:208', 'fr:210', 'fr:213', 'fr:501'];

    public const TO_REVIEW = ['incoming', 'fr:202', 'fr:203', 'fr:204', 'api:received'];

    protected $guarded = ['id'];

    protected $casts = ['metadata' => 'encrypted:array', 'original' => 'encrypted', 'xml' => 'encrypted'];

    protected $hidden = ['original', 'xml', 'metadata'];

    public function events(): HasMany
    {
        return $this->hasMany(ElectronicEvent::class);
    }

    public function source(): string
    {
        if ($this->scope === 'member' && $this->direction === 'in' && ! $this->remote_id) {
            return 'Import personnel';
        }

        return match ($this->scope) {
            'member' => $this->remote_id ? 'SUPER PDP · entreprise' : 'Mes factures', 'demo' => 'Simulation locale', default => 'SUPER PDP · test',
        };
    }

    public function verifyOriginalEvent(): void
    {
        $event = $this->events()->where('token', 'original')->first();
        $proof = $event?->proof;
        if (! $proof || ! hash_equals($this->digest, $proof['sha256'] ?? '')
            || ($proof['xml_sha256'] ?? null) !== ($this->metadata['xml_digest'] ?? null)) {
            throw new DomainException('La preuve de création de ce dossier est absente ou incohérente. Export interrompu.');
        }
    }

    public function verifiedXml(): ?string
    {
        $xml = $this->xml;
        $digest = $this->metadata['xml_digest'] ?? null;
        if ($xml === null && $digest === null) {
            return null;
        }
        if (! $xml || ! hash_equals($digest ?? '', hash('sha256', $xml))) {
            throw new DomainException('Intégrité du XML non confirmée. Export interrompu.');
        }

        return $xml;
    }

    public function bytes(): string
    {
        $raw = base64_decode($this->getAttribute('original'), true);
        if ($raw === false || ! hash_equals($this->digest, hash('sha256', $raw))) {
            throw new DomainException('Intégrité de l’original non confirmée. Téléchargement bloqué.');
        }

        return $raw;
    }
}
