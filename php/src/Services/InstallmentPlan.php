<?php
declare(strict_types=1);

namespace RoeiaPay\Services;

use RoeiaPay\RoeiaPayException;

/**
 * التقسيط — خطط دفع شهرية (ڤاليو، كونتكت، سهولة، تابي، تمارا).
 *
 * هذه الفئة تحسب خطة التقسيط: القسط الشهري والإجمالي والدفعة الأولى.
 * التكامل الحي مع كل شركة تقسيط يحتاج اتفاقية تاجر مع الشركة نفسها،
 * ثم تُمرَّر طريقة الدفع للبوابة الداعمة (مثلاً Tap و Moyasar يدعمان
 * تابي وتمارا في السعودية). راجع docs/installments.md.
 *
 * مثال: مبلغ 1200 جنيه على 12 شهراً بفائدة سنوية 0% = 100 جنيه/شهر.
 */
class InstallmentPlan
{
    /** الشركات المدعومة وبلدانها وحدود أشهرها */
    public const PROVIDERS = [
        'valu' => ['country' => 'EG', 'months' => [6, 12, 18, 24, 36], 'currency' => 'EGP'],
        'contact' => ['country' => 'EG', 'months' => [6, 12, 18, 24], 'currency' => 'EGP'],
        'souhoola' => ['country' => 'EG', 'months' => [6, 12, 18, 24], 'currency' => 'EGP'],
        'tabby' => ['country' => 'SA', 'months' => [4], 'currency' => 'SAR'],
        'tamara' => ['country' => 'SA', 'months' => [3, 4, 6], 'currency' => 'SAR'],
    ];

    /**
     * @param string $provider valu | contact | souhoola | tabby | tamara
     * @param float $annualRate نسبة الفائدة السنوية % (0 = بدون فوائد)
     * @param float $downPayment دفعة أولى تُدفع الآن
     */
    public static function calculate(float $amount, int $months, string $provider = 'valu', float $annualRate = 0.0, float $downPayment = 0.0): array
    {
        $provider = strtolower($provider);
        if (!isset(self::PROVIDERS[$provider])) {
            throw new RoeiaPayException("تقسيط: شركة غير مدعومة: $provider — المدعوم: " . implode(', ', array_keys(self::PROVIDERS)));
        }
        if ($amount <= 0) {
            throw new RoeiaPayException('مبلغ التقسيط يجب أن يكون أكبر من صفر');
        }
        if (!in_array($months, self::PROVIDERS[$provider]['months'], true)) {
            throw new RoeiaPayException("تقسيط: $provider لا يدعم $months شهراً — المدعوم: " . implode(', ', self::PROVIDERS[$provider]['months']));
        }
        if ($downPayment < 0 || $downPayment >= $amount) {
            throw new RoeiaPayException('الدفعة الأولى يجب أن تكون بين صفر والمبلغ الكامل');
        }
        $financed = $amount - $downPayment;
        $interest = $financed * ($annualRate / 100) * ($months / 12);
        $total = round($financed + $interest, 2);
        $monthly = round($total / $months, 2);
        return [
            'provider' => $provider,
            'amount' => $amount,
            'down_payment' => $downPayment,
            'months' => $months,
            'annual_rate' => $annualRate,
            'monthly_amount' => $monthly,
            'total_amount' => $total + $downPayment,
            'total_interest' => round($interest, 2),
            'currency' => self::PROVIDERS[$provider]['currency'],
        ];
    }

    /** كل خطط التقسيط المتاحة لمبلغ معين عند شركة معينة */
    public static function plansFor(float $amount, string $provider = 'valu', float $annualRate = 0.0): array
    {
        $plans = [];
        foreach (self::PROVIDERS[strtolower($provider)]['months'] ?? [] as $m) {
            $plans[] = self::calculate($amount, $m, $provider, $annualRate);
        }
        return $plans;
    }
}
