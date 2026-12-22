<?php

use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\FacturX;
use App\Support\CommercialIdentity;
use Illuminate\Contracts\Console\Kernel;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== ':memory:') {
    fwrite(STDERR, "Utiliser APP_ENV=testing, DB_CONNECTION=sqlite et DB_DATABASE=:memory:.\n");
    exit(1);
}

// No persistent business records, no partner calls, no use of sandbox credentials.
$folder = storage_path('framework/testing/factur-x-'.bin2hex(random_bytes(5)));
if (! mkdir($folder, 0700, true)) {
    exit(1);
}
foreach (['sale', 'supplier', 'franchise', 'multi', 'credit', 'deposit', 'balance'] as $case) {
    $invoice = Example::invoice($case);
    if ($case === 'franchise') {
        $seller = $invoice->seller_snapshot;
        $seller['commercial']['vat_regime'] = 'franchise';
        $seller['tva_number'] = null;
        $invoice->seller_snapshot = $seller;
        $invoice->vat_exemption_reason = CommercialIdentity::REASONS['franchise'];
        $invoice->tax_rate = $invoice->tax_amount = 0;
        $invoice->total = $invoice->subtotal;
    } elseif ($case === 'multi') {
        $items = $invoice->items;
        $items[1]['tax_rate'] = 10;
        $invoice->items = $items;
        $invoice->total = 293;
        $invoice->tax_amount = 43;
    } elseif ($case === 'credit') {
        $invoice->kind = 'credit_note';
        $invoice->setRelation('parentInvoice', Example::invoice('sale'));
        $invoice->due_date = null;
    } elseif ($case === 'deposit') {
        $invoice->kind = 'deposit';
    } elseif ($case === 'balance') {
        $invoice->deposit_deducted = 60;
    }
    $files = app(FacturX::class)->generate($invoice, 'france', '0225:'.$invoice->client_registration_number);
    if (file_put_contents($folder.'/'.$case.'.pdf', $files['pdf']) !== strlen($files['pdf'])) {
        throw new RuntimeException("Échec de l’écriture de l’exemple $case.");
    }
}
echo $folder.PHP_EOL;
