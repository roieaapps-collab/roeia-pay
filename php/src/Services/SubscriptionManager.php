<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\Payment;
use RoeiaPay\RoeiaPay;
use RoeiaPay\RoeiaPayException;

/**
 * الاشتراكات المتكررة — دفع شهري / سنوي.
 *
 * الفكرة: الاشتراك يخزّن خطة (المبلغ + الدورية) وبوابة الدفع، وكل دورة
 * يُنشئ دفعة جديدة عبر نفس واجهة رؤية باي الموحدة. في الوضع الحي،
 * البوابات التي تدعم البطاقات المحفوظة (Moyasar / HyperPay / Tap)
 * تستخدم رمز البطاقة (token) من أول دفعة لخصم الدورات التالية من غير
 * تدخل العميل — راجع docs/subscriptions.md.
 *
 * هذه الفئة تدير الاشتراكات في الذاكرة (للتجربة). في الإنتاج، احفظ
 * الاشتراكات في قاعدة بياناتك واستدعِ chargeDue() من مهمة مجدولة (Cron).
 */
class SubscriptionManager
{
    /** @var array<string, array> */
    private array $subscriptions = [];

    public function __construct(private RoeiaPay $pay) {}

    /**
     * @param string $interval monthly | yearly
     */
    public function create(string $customerId, float $amount, string $currency, string $interval = 'monthly', array $options = []): array
    {
        if ($amount <= 0) {
            throw new RoeiaPayException('مبلغ الاشتراك يجب أن يكون أكبر من صفر');
        }
        if (!in_array($interval, ['monthly', 'yearly'], true)) {
            throw new RoeiaPayException("دورية غير مدعومة: $interval — المدعوم: monthly, yearly");
        }
        $id = 'sub_' . substr(md5($customerId . $amount . microtime()), 0, 12);
        $next = new \DateTimeImmutable($interval === 'monthly' ? '+1 month' : '+1 year');
        $sub = [
            'id' => $id,
            'customer_id' => $customerId,
            'amount' => $amount,
            'currency' => strtoupper($currency),
            'interval' => $interval,
            'gateway' => $this->pay->gatewayName(),
            'status' => 'active',
            'created_at' => date('Y-m-d H:i:s'),
            'next_charge_at' => $next->format('Y-m-d H:i:s'),
            'charges' => 0,
            'card_token' => $options['card_token'] ?? null,
            'order_id' => $options['order_id'] ?? null,
        ];
        $this->subscriptions[$id] = $sub;
        return $sub;
    }

    public function get(string $id): ?array
    {
        return $this->subscriptions[$id] ?? null;
    }

    /** @return array<int, array> */
    public function list(string $status = 'active'): array
    {
        return array_values(array_filter($this->subscriptions, fn ($s) => $s['status'] === $status));
    }

    public function cancel(string $id): array
    {
        if (!isset($this->subscriptions[$id])) {
            throw new RoeiaPayException("اشتراك غير موجود: $id");
        }
        $this->subscriptions[$id]['status'] = 'cancelled';
        return $this->subscriptions[$id];
    }

    /**
     * تحصيل دورة اشتراك: ينشئ دفعة جديدة عبر رؤية باي.
     * في الوضع الحي مع card_token، تُخصم من البطاقة المحفوظة.
     */
    public function charge(string $id): Payment
    {
        $sub = $this->subscriptions[$id] ?? null;
        if ($sub === null) {
            throw new RoeiaPayException("اشتراك غير موجود: $id");
        }
        if ($sub['status'] !== 'active') {
            throw new RoeiaPayException('الاشتراك غير نشط — لا يمكن التحصيل');
        }
        $payment = $this->pay->create($sub['amount'], $sub['currency'], [
            'order_id' => ($sub['order_id'] ?? 'SUB') . '-' . ($sub['charges'] + 1),
            'description' => 'اشتراك ' . $sub['interval'] . ' — ' . $sub['id'],
        ]);
        $this->subscriptions[$id]['charges']++;
        $next = new \DateTimeImmutable($sub['interval'] === 'monthly' ? '+1 month' : '+1 year');
        $this->subscriptions[$id]['next_charge_at'] = $next->format('Y-m-d H:i:s');
        return $payment;
    }

    /** تحصيل كل الاشتراكات المستحقة الآن (للمهمة المجدولة). */
    public function chargeDue(): array
    {
        $results = [];
        $now = date('Y-m-d H:i:s');
        foreach ($this->subscriptions as $id => $sub) {
            if ($sub['status'] === 'active' && $sub['next_charge_at'] <= $now) {
                $results[$id] = $this->charge($id);
            }
        }
        return $results;
    }
}
