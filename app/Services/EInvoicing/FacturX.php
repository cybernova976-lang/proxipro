<?php

namespace App\Services\EInvoicing;

use App\Models\ProInvoice;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

final class FacturX
{
    public function __construct(private Cii $cii) {}

    /** @return array{pdf:string,xml:string} */
    public function generate(ProInvoice $invoice, string $destination, ?string $address = null, ?SandboxPair $pair = null): array
    {
        $xml = $this->cii->build($invoice, $destination, $address, $pair);
        $user = $invoice->exists ? $invoice->user : new User;
        $html = view('pro.invoice-pdf', [
            'user' => $user, 'invoice' => $invoice, 'toolExport' => ! $invoice->exists,
            'statusLabel' => $invoice->exists ? $invoice->getStatusLabel() : 'EXEMPLE FICTIF',
        ])->render();
        $dom = new Dompdf(new Options([
            'isPdfAEnabled' => true, 'isRemoteEnabled' => false, 'isPhpEnabled' => false,
            'defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true,
        ]));
        $dom->loadHtml($html, 'UTF-8');
        $dom->setPaper('A4');
        $dom->render();
        $pdf = $dom->getCanvas()->get_cpdf();
        $pdf->setAdditionalXmpRdf($this->metadata());
        $file = tmpfile();
        if (! $file) {
            throw new RuntimeException('Fichier temporaire indisponible.');
        }
        try {
            if (fwrite($file, $xml) !== strlen($xml) || ! fflush($file)) {
                throw new RuntimeException('Impossible de préparer le fichier XML.');
            }
            $pdf->addEmbeddedFile(stream_get_meta_data($file)['uri'], 'factur-x.xml',
                'Factur-X EN 16931', 'text/xml', [$pdf->catalogId => 'Alternative']);

            return ['pdf' => $dom->output(), 'xml' => $xml];
        } finally {
            fclose($file);
        }
    }

    private function metadata(): string
    {
        $namespace = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';
        $properties = '';
        foreach (['DocumentType' => 'Type of hybrid document', 'DocumentFileName' => 'Embedded XML file name',
            'Version' => 'Version of the Factur-X standard', 'ConformanceLevel' => 'Factur-X profile'] as $name => $label) {
            $properties .= <<<XML
                <rdf:li rdf:parseType="Resource">
                <pdfaProperty:name>$name</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType>
                <pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>$label</pdfaProperty:description>
                </rdf:li>
                XML;
        }

        return <<<XML
            <rdf:Description rdf:about="" xmlns:fx="$namespace">
            <fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>factur-x.xml</fx:DocumentFileName>
            <fx:Version>1.0</fx:Version><fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>
            </rdf:Description>
            <rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/"
              xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">
            <pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">
            <pdfaSchema:schema>Factur-X PDF/A Extension Schema</pdfaSchema:schema>
            <pdfaSchema:namespaceURI>$namespace</pdfaSchema:namespaceURI><pdfaSchema:prefix>fx</pdfaSchema:prefix>
            <pdfaSchema:property><rdf:Seq>$properties</rdf:Seq></pdfaSchema:property>
            </rdf:li></rdf:Bag></pdfaExtension:schemas>
            </rdf:Description>
            XML;
    }
}
