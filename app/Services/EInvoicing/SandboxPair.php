<?php

namespace App\Services\EInvoicing;

use App\Models\ProInvoice;
use DomainException;

/** SUPER PDP's two preconfigured companies. Their dummy numbers are not French SIRENs. */
final class SandboxPair
{
    private const COMPANIES = [
        '000000002' => ['Burger Queen', '809 avenue du Languedoc, 12100 Millau'],
        '000000001' => ['Tricatel', 'Avenue de la République, 37170 Chambray-lès-Tours'],
    ];

    private function __construct(
        public readonly string $seller,
        public readonly string $buyer,
        public readonly string $sender,
        public readonly string $recipient,
    ) {}

    public static function configured(): ?self
    {
        $cfg = config('einvoicing.sandbox');
        if (blank($cfg['buyer_company_id'] ?? null)) {
            return null;
        }
        $seller = (string) $cfg['seller'];
        $buyer = (string) $cfg['buyer'];
        $from = (string) $cfg['company_id'];
        $to = (string) $cfg['buyer_company_id'];
        if (! isset(self::COMPANIES[$seller], self::COMPANIES[$buyer]) || $seller === $buyer
            || ! preg_match('/^[1-9]\d{0,14}$/D', $from) || ! preg_match('/^[1-9]\d{0,14}$/D', $to) || $from === $to) {
            throw new DomainException('Vérifiez les deux entreprises préconfigurées du bac à sable.');
        }

        return new self($seller, $buyer, '0225:315143296_'.$from, '0225:315143296_'.$to);
    }

    public function company(string $number): array
    {
        return self::COMPANIES[$number];
    }

    public function checkExample(ProInvoice $invoice, ?string $address): void
    {
        $business = $invoice->client_type === 'business';
        if ($invoice->exists || $invoice->getKey() !== null || $invoice->user_id !== null
            || ! str_starts_with((string) $invoice->invoice_number, 'TEST-')
            || ($invoice->seller_snapshot['name'] ?? '') !== self::COMPANIES[$this->seller][0]
            || substr($invoice->seller_snapshot['siret'] ?? '', 0, 9) !== $this->seller
            || $invoice->client_registration_number !== ($business ? $this->buyer : null)
            || $address !== ($business ? $this->recipient : null)) {
            throw new DomainException('Seuls les exemples du couple de test sont autorisés.');
        }
    }

    /** The sample endpoint can return a random buyer. Require both pinned identities and both exact addresses. */
    public function matches(array $sample): bool
    {
        foreach (['seller' => [$this->seller, $this->sender], 'buyer' => [$this->buyer, $this->recipient]] as $role => [$id, $address]) {
            $party = $sample[$role] ?? [];

            if (($party['legal_registration_identifier']['scheme'] ?? null) !== '0002'
                || ($party['legal_registration_identifier']['value'] ?? null) !== $id
                || ($party['electronic_address']['scheme'] ?? null) !== '0225'
                || ($party['electronic_address']['value'] ?? null) !== substr($address, 5)) {
                return false;
            }
        }

        return true;
    }
}
