<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\RoeiaPayException;

/**
 * مخزن المدفوعات — SQLite إن توفّر، وإلا ملف JSON (من غير أي مكتبة خارجية).
 * يسجّل كل دفعة واسترداد، ويحسب الإجماليات، ويصدّر CSV.
 *
 * الاستخدام في مشروعك: بعد كل $pay->create() و $pay->verify() سجّل النتيجة:
 *   $store->record($payment->toArray());
 * ثم اعرضها في لوحة المتابعة dashboard/index.php
 */
class PaymentStore
{
    private ?\PDO $pdo = null;
    private string $jsonPath;

    public function __construct(string $dbPath)
    {
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $this->jsonPath = $dbPath . '.json';
        if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->pdo = new \PDO('sqlite:' . $dbPath);
            $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS payments (
                id TEXT PRIMARY KEY,
                gateway TEXT NOT NULL,
                order_id TEXT,
                amount REAL NOT NULL,
                currency TEXT NOT NULL,
                status TEXT NOT NULL,
                created_at TEXT NOT NULL
            )");
        }
    }

    /** @return array<int, array> */
    private function jsonRows(): array
    {
        if (!file_exists($this->jsonPath)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->jsonPath), true);
        return is_array($data) ? $data : [];
    }

    private function jsonSave(array $rows): void
    {
        file_put_contents($this->jsonPath, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function record(array $payment): void
    {
        if (empty($payment['id'])) {
            throw new RoeiaPayException('تسجيل الدفعة يحتاج id');
        }
        $row = [
            'id' => $payment['id'],
            'gateway' => $payment['gateway'] ?? '',
            'order_id' => $payment['order_id'] ?? null,
            'amount' => $payment['amount'] ?? 0,
            'currency' => $payment['currency'] ?? '',
            'status' => $payment['status'] ?? 'pending',
            'created_at' => date('Y-m-d H:i:s'),
        ];
        if ($this->pdo !== null) {
            $stmt = $this->pdo->prepare(
                "INSERT INTO payments (id, gateway, order_id, amount, currency, status, created_at)
                 VALUES (:id, :gateway, :order_id, :amount, :currency, :status, :created_at)
                 ON CONFLICT(id) DO UPDATE SET status = excluded.status"
            );
            $stmt->execute($row);
            return;
        }
        $rows = $this->jsonRows();
        $found = false;
        foreach ($rows as $i => $r) {
            if ($r['id'] === $row['id']) { $rows[$i]['status'] = $row['status']; $found = true; }
        }
        if (!$found) { $rows[] = $row; }
        $this->jsonSave($rows);
    }

    /** @return array<int, array> */
    public function list(?string $gateway = null, ?string $status = null, int $limit = 100): array
    {
        if ($this->pdo === null) {
            $rows = array_reverse($this->jsonRows());
            $rows = array_values(array_filter($rows, fn ($r) => ($gateway === null || $r['gateway'] === $gateway) && ($status === null || $r['status'] === $status)));
            return array_slice($rows, 0, $limit);
        }
        $sql = "SELECT * FROM payments WHERE 1=1";
        $params = [];
        if ($gateway !== null) { $sql .= " AND gateway = :gateway"; $params['gateway'] = $gateway; }
        if ($status !== null) { $sql .= " AND status = :status"; $params['status'] = $status; }
        $sql .= " ORDER BY created_at DESC LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) { $stmt->bindValue($k, $v); }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<int, array> كل المدفوعات من غير فلترة (للحسابات) */
    private function allRows(): array
    {
        return $this->list(null, null, 10000);
    }

    /** إجماليات: مبيعات ناجحة، مسترد، قيد الانتظار، عدد المدفوعات */
    public function totals(): array
    {
        $out = ['paid_total' => 0.0, 'paid_count' => 0, 'refunded_total' => 0.0, 'pending_count' => 0, 'failed_count' => 0];
        foreach ($this->allRows() as $r) {
            if ($r['status'] === 'paid') { $out['paid_total'] += (float) $r['amount']; $out['paid_count']++; }
            if ($r['status'] === 'refunded') { $out['refunded_total'] += (float) $r['amount']; }
            if ($r['status'] === 'pending') { $out['pending_count']++; }
            if ($r['status'] === 'failed') { $out['failed_count']++; }
        }
        return $out;
    }

    /** مبيعات حسب البوابة */
    public function salesByGateway(): array
    {
        $out = [];
        foreach ($this->allRows() as $r) {
            if ($r['status'] !== 'paid') { continue; }
            $out[$r['gateway']] = $out[$r['gateway']] ?? ['count' => 0, 'total' => 0.0];
            $out[$r['gateway']]['count']++;
            $out[$r['gateway']]['total'] += (float) $r['amount'];
        }
        return $out;
    }

    /** تصدير CSV لكل المدفوعات */
    public function exportCsv(): string
    {
        $rows = $this->list(null, null, 10000);
        $csv = "id,gateway,order_id,amount,currency,status,created_at\n";
        foreach ($rows as $r) {
            $csv .= implode(',', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', $r)) . "\n";
        }
        return $csv;
    }
}
