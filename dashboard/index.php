<?php
// لوحة تحكم رؤية باي الحقيقية — PHP + SQLite
// الاستخدام: ضع هذا المجلد على سيرفر PHP، وافتح dashboard/index.php
// يسجّل المدفوعات عبر PaymentStore::record() بعد كل دفعة ناجحة.
// تصدير CSV: dashboard/index.php?export=csv
declare(strict_types=1);

require __DIR__ . '/../php/src/Core.php';
require __DIR__ . '/../php/src/Services/PaymentStore.php';

use RoeiaPay\Services\PaymentStore;

$store = new PaymentStore(__DIR__ . '/data/payments.db');

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="roeia-payments.csv"');
    echo "\xEF\xBB\xBF" . $store->exportCsv();
    exit;
}

// بيانات تجريبية للعرض الأول فقط (إذا كانت القاعدة فارغة)
if (count($store->list()) === 0) {
    foreach ([
        ['id' => 'paymob_101', 'gateway' => 'paymob', 'order_id' => 'ORD-1001', 'amount' => 250, 'currency' => 'EGP', 'status' => 'paid'],
        ['id' => 'moyasar_102', 'gateway' => 'moyasar', 'order_id' => 'ORD-1002', 'amount' => 99, 'currency' => 'SAR', 'status' => 'paid'],
        ['id' => 'hyperpay_103', 'gateway' => 'hyperpay', 'order_id' => 'ORD-1003', 'amount' => 349, 'currency' => 'SAR', 'status' => 'pending'],
        ['id' => 'tap_104', 'gateway' => 'tap', 'order_id' => 'ORD-1004', 'amount' => 120, 'currency' => 'SAR', 'status' => 'refunded'],
        ['id' => 'stripe_105', 'gateway' => 'stripe', 'order_id' => 'ORD-1005', 'amount' => 75, 'currency' => 'USD', 'status' => 'paid'],
    ] as $p) {
        $store->record($p);
    }
}

$gateway = $_GET['gateway'] ?? null;
$status = $_GET['status'] ?? null;
$gateway = $gateway === '' ? null : $gateway;
$status = $status === '' ? null : $status;
$payments = $store->list($gateway, $status);
$totals = $store->totals();
$byGateway = $store->salesByGateway();
$statusAr = ['paid' => 'مدفوع', 'pending' => 'قيد الانتظار', 'refunded' => 'مسترد', 'failed' => 'فاشل'];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>لوحة رؤية باي</title>
<style>
  * { box-sizing: border-box; }
  body { font-family: system-ui, sans-serif; margin: 0; background: #f4f6f8; color: #1a1a1a; }
  header { background: #0f766e; color: #fff; padding: 18px 24px; }
  header h1 { margin: 0; font-size: 20px; }
  main { max-width: 960px; margin: 0 auto; padding: 20px; }
  .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 20px; }
  .card { background: #fff; border-radius: 10px; padding: 16px; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
  .card b { display: block; font-size: 24px; margin-top: 6px; }
  .card span { color: #666; font-size: 13px; }
  .filters { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
  select, a.btn { padding: 8px 10px; border: 1px solid #ccc; border-radius: 8px; font-family: inherit; background: #fff; text-decoration: none; color: #0f766e; }
  table { width: 100%; background: #fff; border-collapse: collapse; border-radius: 10px; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
  th, td { padding: 10px 12px; text-align: right; border-bottom: 1px solid #eee; font-size: 14px; }
  th { background: #f0fdfa; color: #0f766e; }
  .paid { color: #15803d; font-weight: bold; } .pending { color: #b45309; font-weight: bold; }
  .refunded { color: #6b7280; font-weight: bold; } .failed { color: #b91c1c; font-weight: bold; }
  .note { color: #666; font-size: 13px; margin-top: 14px; }
</style>
</head>
<body>
<header><h1>لوحة رؤية باي</h1></header>
<main>
  <div class="cards">
    <div class="card"><span>إجمالي المبيعات الناجحة</span><b><?= number_format($totals['paid_total'], 2) ?></b></div>
    <div class="card"><span>مدفوعات ناجحة</span><b><?= $totals['paid_count'] ?></b></div>
    <div class="card"><span>مبالغ مستردة</span><b><?= number_format($totals['refunded_total'], 2) ?></b></div>
    <div class="card"><span>قيد الانتظار</span><b><?= $totals['pending_count'] ?></b></div>
  </div>

  <h3>المبيعات حسب البوابة</h3>
  <p><?php foreach ($byGateway as $gw => $v): ?><b><?= htmlspecialchars($gw) ?>:</b> <?= $v['count'] ?> دفعة — <?= number_format($v['total'], 2) ?> &nbsp; <?php endforeach; ?></p>

  <form class="filters" method="get">
    <select name="gateway" onchange="this.form.submit()">
      <option value="">كل البوابات</option>
      <?php foreach (['paymob','fawry','moyasar','hyperpay','tap','paytabs','stripe','myfatoorah','checkout'] as $g): ?>
        <option value="<?= $g ?>" <?= $gateway === $g ? 'selected' : '' ?>><?= $g ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status" onchange="this.form.submit()">
      <option value="">كل الحالات</option>
      <?php foreach ($statusAr as $k => $v): ?>
        <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option>
      <?php endforeach; ?>
    </select>
    <a class="btn" href="?export=csv">تصدير CSV</a>
  </form>

  <table>
    <thead><tr><th>رقم الدفع</th><th>الطلب</th><th>البوابة</th><th>المبلغ</th><th>الحالة</th><th>التاريخ</th></tr></thead>
    <tbody>
      <?php foreach ($payments as $p): ?>
      <tr>
        <td><?= htmlspecialchars($p['id']) ?></td>
        <td><?= htmlspecialchars((string) $p['order_id']) ?></td>
        <td><?= htmlspecialchars($p['gateway']) ?></td>
        <td><?= number_format((float) $p['amount'], 2) ?> <?= htmlspecialchars($p['currency']) ?></td>
        <td class="<?= htmlspecialchars($p['status']) ?>"><?= $statusAr[$p['status']] ?? $p['status'] ?></td>
        <td><?= htmlspecialchars($p['created_at']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p class="note">تُسجَّل المدفوعات الحقيقية باستدعاء <code>$store-&gt;record($payment-&gt;toArray())</code> بعد كل دفعة. قاعدة البيانات: <code>dashboard/data/payments.db</code> (SQLite).</p>
</main>
</body>
</html>
