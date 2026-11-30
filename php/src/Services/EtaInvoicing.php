<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\HttpClient;
use RoeiaPay\RoeiaPayException;

/**
 * الفاتورة الإلكترونية المصرية — مصلحة الضرائب (ETA).
 * Preprod: https://api.preprod.invoicing.eta.gov.eg/api/v1
 * Live:    https://api.invoicing.eta.gov.eg/api/v1
 *
 * 1) POST /connect/token {client_id, client_secret, grant_type: client_credentials, scope: InvoicingAPI}
 *    -> access_token
 * 2) POST /api/v1.0/documentsubmissions {documents: [...]} -> acceptedDocuments [{uuid}]
 * 3) GET  /api/v1.0/documents/{uuid}/raw  -> حالة المستند
 *
 * ملاحظة مهمة: إرسال فاتورة حقيقية يحتاج توقيعاً إلكترونياً (XML Signature) بشهادة
 * مسجلة في منظومة الفاتورة، وحساب تاجر على بوابة ETA. هذه المكتبة تبني المستند
 * وتتحقق من حقوله وحساباته، وترسله في وضع Mock من غير توقيع، وفي الوضع الحي
 * ترسله كما هو — والتوقيع يتم عبر خدمة التوقيع الخاصة بك (راجع docs/e-invoicing.md).
 * التوثيق: https://sdk.invoicing.eta.gov.eg/
 */
class EtaInvoicing
{
    private ?string $token = null;
    private bool $mock;
    private string $mode;

    public function __construct(private array $config, bool $mock = false, string $mode = 'sandbox')
    {
        $this->mock = $mock;
        $this->mode = $mode;
    }

    public function name(): string { return 'eta'; }

    private function base(): string
    {
        return $this->mode === 'live'
            ? 'https://api.invoicing.eta.gov.eg/api/v1'
            : 'https://api.preprod.invoicing.eta.gov.eg/api/v1';
    }

    private function requireKeys(): void
    {
        foreach (['client_id', 'client_secret'] as $k) {
            if (empty($this->config[$k])) {
                throw new RoeiaPayException("ETA: الإعداد '$k' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.");
            }
        }
    }

    /**
     * بناء مستند فاتورة من بيانات مبسطة والتحقق منه.
     * $data: issuer[name, id, type], receiver[name, id, type], lines[{description, quantity, unitPrice, itemCode}],
     *        taxRate (افتراضي 14%), currency (افتراضي EGP)
     * يرجع المستند الكامل الجاهز للإرسال.
     */
    public static function buildInvoice(array $data): array
    {
        foreach (['issuer', 'receiver', 'lines'] as $k) {
            if (empty($data[$k])) {
                throw new RoeiaPayException("ETA: بيانات الفاتورة ناقصة: '$k'");
            }
        }
        if (empty($data['lines']) || !is_array($data['lines'])) {
            throw new RoeiaPayException('ETA: الفاتورة تحتاج سطراً واحداً على الأقل');
        }
        $taxRate = (float) ($data['taxRate'] ?? 14.0);
        $lines = [];
        $net = 0.0;
        foreach ($data['lines'] as $i => $line) {
            $qty = (float) ($line['quantity'] ?? 1);
            $price = (float) ($line['unitPrice'] ?? 0);
            if ($qty <= 0 || $price < 0) {
                throw new RoeiaPayException("ETA: سطر الفاتورة رقم " . ($i + 1) . " فيه كمية أو سعر غير صالح");
            }
            $total = round($qty * $price, 2);
            $net += $total;
            $lines[] = [
                'description' => $line['description'] ?? 'Item',
                'itemType' => 'EGS',
                'itemCode' => $line['itemCode'] ?? 'EG-000000',
                'unitType' => 'EA',
                'quantity' => $qty,
                'unitValue' => ['currencySold' => $data['currency'] ?? 'EGP', 'amountEGP' => $price],
                'salesTotal' => $total,
                'netTotal' => $total,
                'valueDifference' => 0,
                'totalTaxableFees' => 0,
                'itemsDiscount' => 0,
                'taxableItems' => [[
                    'taxType' => 'T1', 'amount' => round($total * $taxRate / 100, 2),
                    'subType' => 'V009', 'rate' => $taxRate,
                ]],
            ];
        }
        $net = round($net, 2);
        $tax = round($net * $taxRate / 100, 2);
        return [
            'issuer' => [
                'address' => ['branchID' => '0', 'country' => 'EG', 'governate' => 'Cairo', 'regionCity' => 'Cairo', 'street' => 'NA', 'buildingNumber' => '0'],
                'type' => $data['issuer']['type'] ?? 'B',
                'id' => $data['issuer']['id'] ?? '',
                'name' => $data['issuer']['name'] ?? '',
            ],
            'receiver' => [
                'address' => ['branchID' => '0', 'country' => 'EG', 'governate' => 'Cairo', 'regionCity' => 'Cairo', 'street' => 'NA', 'buildingNumber' => '0'],
                'type' => $data['receiver']['type'] ?? 'P',
                'id' => $data['receiver']['id'] ?? '',
                'name' => $data['receiver']['name'] ?? '',
            ],
            'documentType' => 'I',
            'documentTypeVersion' => '1.0',
            'dateTimeIssued' => gmdate('Y-m-d\TH:i:s\Z'),
            'taxpayerActivityCode' => $data['activityCode'] ?? '0000',
            'internalID' => $data['internalID'] ?? ('INV-' . date('YmdHis')),
            'invoiceLines' => $lines,
            'totalSalesAmount' => $net + $tax,
            'totalDiscountAmount' => 0,
            'netAmount' => $net,
            'taxTotals' => [['taxType' => 'T1', 'amount' => $tax]],
            'totalAmount' => $net + $tax,
            'extraDiscountAmount' => 0,
            'totalItemsDiscountAmount' => 0,
        ];
    }

    public function login(): string
    {
        if ($this->mock) {
            $this->token = 'mock_eta_token';
            return $this->token;
        }
        $this->requireKeys();
        $res = HttpClient::postJson($this->base() . '/connect/token', [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'grant_type' => 'client_credentials',
            'scope' => 'InvoicingAPI',
        ]);
        $token = (string) ($res['access_token'] ?? '');
        if ($token === '') {
            throw new RoeiaPayException('ETA: فشل تسجيل الدخول — تحقق من client_id و client_secret');
        }
        $this->token = $token;
        return $token;
    }

    /** إرسال فاتورة مبنية بـ buildInvoice(). يرجع uuid المستند. */
    public function submitInvoice(array $invoice): array
    {
        if ($this->mock) {
            return [
                'uuid' => 'eta_mock_' . substr(md5($invoice['internalID'] ?? 'x'), 0, 12),
                'status' => 'Submitted',
                'totalAmount' => $invoice['totalAmount'] ?? 0,
            ];
        }
        $token = $this->token ?? $this->login();
        $res = HttpClient::postJson($this->base() . '/api/v1.0/documentsubmissions', [
            'documents' => [$invoice],
        ], ['Authorization: Bearer ' . $token]);
        $accepted = $res['acceptedDocuments'] ?? [];
        if (empty($accepted)) {
            throw new RoeiaPayException('ETA: لم تُقبل الفاتورة — ' . json_encode($res, JSON_UNESCAPED_UNICODE));
        }
        return ['uuid' => (string) ($accepted[0]['uuid'] ?? ''), 'status' => 'Submitted'];
    }

    public function getDocumentStatus(string $uuid): array
    {
        if ($this->mock) {
            return ['uuid' => $uuid, 'status' => 'Valid', 'totalAmount' => 0];
        }
        $token = $this->token ?? $this->login();
        return HttpClient::getJson($this->base() . '/api/v1.0/documents/' . urlencode($uuid) . '/raw', ['Authorization: Bearer ' . $token]);
    }
}
