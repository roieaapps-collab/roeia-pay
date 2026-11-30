<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

/**
 * مولّد الفواتير — فاتورة HTML عربية جاهزة للطباعة كـ PDF.
 * افتح الملف في المتصفح ثم: طباعة ← حفظ كـ PDF.
 * (من غير أي مكتبة خارجية — الفاتورة HTML نظيفة باتجاه RTL.)
 */
class InvoiceGenerator
{
    public static function buildHtml(array $payment, array $seller = [], array $buyer = []): string
    {
        $amount = number_format((float) ($payment['amount'] ?? 0), 2) . ' ' . ($payment['currency'] ?? '');
        $sellerName = htmlspecialchars($seller['name'] ?? 'شركة رؤية');
        $buyerName = htmlspecialchars($buyer['name'] ?? 'العميل');
        $orderId = htmlspecialchars((string) ($payment['order_id'] ?? ''));
        $paymentId = htmlspecialchars((string) ($payment['id'] ?? ''));
        $gateway = htmlspecialchars((string) ($payment['gateway'] ?? ''));
        $date = date('Y-m-d H:i');
        return <<<HTML
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><title>فاتورة $orderId</title>
<style>body{font-family:system-ui;margin:40px;color:#1a1a1a}h1{color:#0f766e}table{width:100%;border-collapse:collapse;margin-top:20px}th,td{border:1px solid #ddd;padding:10px;text-align:right}th{background:#f0fdfa}</style>
</head>
<body>
<h1>فاتورة دفع</h1>
<p>من: <b>$sellerName</b></p>
<p>إلى: <b>$buyerName</b></p>
<p>التاريخ: $date</p>
<table>
<tr><th>البيان</th><th>القيمة</th></tr>
<tr><td>رقم الطلب</td><td>$orderId</td></tr>
<tr><td>رقم الدفع</td><td>$paymentId</td></tr>
<tr><td>بوابة الدفع</td><td>$gateway</td></tr>
<tr><td>المبلغ</td><td><b>$amount</b></td></tr>
</table>
<p style="margin-top:30px;color:#666">شكراً لتعاملك معنا — رؤية باي</p>
</body>
</html>
HTML;
    }

    public static function save(array $payment, string $path, array $seller = [], array $buyer = []): string
    {
        file_put_contents($path, self::buildHtml($payment, $seller, $buyer));
        return $path;
    }
}
