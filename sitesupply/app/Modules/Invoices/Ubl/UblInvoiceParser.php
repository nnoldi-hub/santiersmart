<?php

namespace App\Modules\Invoices\Ubl;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use InvalidArgumentException;

/**
 * Citește o factură (sau notă de credit / storno) UBL 2.1 în format CIUS-RO, așa cum o descarci din SPV / e-Factura.
 */
class UblInvoiceParser
{
    private const NS = [
        'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
        'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
        'inv' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
        'cn' => 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2',
    ];

    /**
     * @return array<string, mixed>
     */
    public function parse(string $xml): array
    {
        $xml = preg_replace('/^\xEF\xBB\xBF/', '', $xml) ?? $xml;   // BOM

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || ! $dom->documentElement) {
            throw new InvalidArgumentException('Fișierul nu este un XML valid.');
        }

        $root = $dom->documentElement->localName;
        if (! in_array($root, ['Invoice', 'CreditNote'], true)) {
            throw new InvalidArgumentException('XML-ul nu este o factură e-Factura (rădăcina este „'.$root.'”).');
        }

        $isCredit = $root === 'CreditNote';
        $x = new DOMXPath($dom);
        foreach (self::NS as $prefix => $uri) {
            $x->registerNamespace($prefix, $uri);
        }

        $r = $isCredit ? '/cn:CreditNote' : '/inv:Invoice';
        $supplier = "$r/cac:AccountingSupplierParty/cac:Party";

        $data = [
            'type' => $isCredit ? 'storno' : 'factura',
            'number' => $this->text($x, "$r/cbc:ID") ?? '',
            'issue_date' => $this->text($x, "$r/cbc:IssueDate") ?? date('Y-m-d'),
            'due_date' => $this->text($x, "$r/cbc:DueDate") ?? $this->text($x, "$r/cac:PaymentMeans/cbc:PaymentDueDate"),
            'currency' => $this->text($x, "$r/cbc:DocumentCurrencyCode") ?? 'RON',
            'supplier_name' => $this->text($x, "$supplier/cac:PartyLegalEntity/cbc:RegistrationName")
                ?? $this->text($x, "$supplier/cac:PartyName/cbc:Name"),
            'supplier_cui' => $this->text($x, "$supplier/cac:PartyTaxScheme/cbc:CompanyID")
                ?? $this->text($x, "$supplier/cac:PartyLegalEntity/cbc:CompanyID"),
            'order_reference' => $this->text($x, "$r/cac:OrderReference/cbc:ID")
                ?? $this->text($x, "$r/cac:OrderReference/cbc:SalesOrderID"),
            'total_net' => $this->number($x, "$r/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount"),
            'total_vat' => $this->number($x, "$r/cac:TaxTotal/cbc:TaxAmount"),
            'total' => $this->number($x, "$r/cac:LegalMonetaryTotal/cbc:PayableAmount")
                ?: $this->number($x, "$r/cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount"),
            'lines' => [],
        ];

        $lineTag = $isCredit ? 'cac:CreditNoteLine' : 'cac:InvoiceLine';
        $qtyTag = $isCredit ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity';

        foreach ($x->query("$r/$lineTag") ?: [] as $i => $line) {
            $qtyNode = $this->node($x, $qtyTag, $line);
            $baseQty = $this->number($x, 'cac:Price/cbc:BaseQuantity', $line) ?: 1;

            $data['lines'][] = [
                'position' => $i + 1,
                'supplier_code' => $this->text($x, 'cac:Item/cac:SellersItemIdentification/cbc:ID', $line),
                'ean' => $this->text($x, 'cac:Item/cac:StandardItemIdentification/cbc:ID', $line),
                'description' => $this->text($x, 'cac:Item/cbc:Name', $line) ?? $this->text($x, 'cac:Item/cbc:Description', $line),
                'quantity' => (float) ($qtyNode?->textContent ?? 0),
                'unit_code' => $qtyNode instanceof DOMElement ? ($qtyNode->getAttribute('unitCode') ?: null) : null,
                'unit_price' => $this->text($x, 'cac:Price/cbc:PriceAmount', $line) !== null
                    ? $this->number($x, 'cac:Price/cbc:PriceAmount', $line) / $baseQty
                    : null,
                'net_amount' => $this->number($x, 'cbc:LineExtensionAmount', $line),
                'vat_percent' => $this->text($x, 'cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', $line) !== null
                    ? $this->number($x, 'cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', $line)
                    : null,
            ];
        }

        if ($data['number'] === '') {
            throw new InvalidArgumentException('Factura nu are număr.');
        }

        return $data;
    }

    private function node(DOMXPath $x, string $path, ?DOMNode $context = null): ?DOMNode
    {
        $list = $x->query($path, $context);

        return $list === false ? null : $list->item(0);
    }

    private function text(DOMXPath $x, string $path, ?DOMNode $context = null): ?string
    {
        $node = $this->node($x, $path, $context);
        $value = $node ? trim(preg_replace('/\s+/', ' ', $node->textContent) ?? '') : '';

        return $value === '' ? null : $value;
    }

    private function number(DOMXPath $x, string $path, ?DOMNode $context = null): float
    {
        return (float) ($this->text($x, $path, $context) ?? 0);
    }
}
