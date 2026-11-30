<?php
declare(strict_types=1);

namespace RoeiaPay;

/**
 * عميل HTTP بسيط بـ cURL — من غير أي مكتبة خارجية.
 * في وضع Mock لا يرسل أي طلب حقيقي.
 */
class HttpClient
{
    public static function postJson(string $url, array $data, array $headers = []): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RoeiaPayException('تعذر تهيئة اتصال HTTP');
        }
        $body = json_encode($data, JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            throw new RoeiaPayException('تعذر ترميز بيانات الطلب');
        }
        $allHeaders = array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $allHeaders,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false || $response === '') {
            throw new RoeiaPayException('فشل الاتصال ببوابة الدفع: ' . $error);
        }
        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            throw new RoeiaPayException('رد غير صالح من بوابة الدفع (HTTP ' . $httpCode . ')');
        }
        if ($httpCode >= 400) {
            $msg = $decoded['message'] ?? $decoded['error'] ?? ('خطأ من بوابة الدفع (HTTP ' . $httpCode . ')');
            throw new RoeiaPayException((string) $msg);
        }
        return $decoded;
    }

    /** إرسال نموذج application/x-www-form-urlencoded (مثل Stripe). */
    public static function postForm(string $url, array $data, array $headers = []): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RoeiaPayException('تعذر تهيئة اتصال HTTP');
        }
        $allHeaders = array_merge(['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], $headers);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_HTTPHEADER => $allHeaders,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false || $response === '') {
            throw new RoeiaPayException('فشل الاتصال ببوابة الدفع: ' . $error);
        }
        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            throw new RoeiaPayException('رد غير صالح من بوابة الدفع (HTTP ' . $httpCode . ')');
        }
        if ($httpCode >= 400) {
            $msg = $decoded['error']['message'] ?? $decoded['message'] ?? $decoded['error'] ?? ('خطأ من بوابة الدفع (HTTP ' . $httpCode . ')');
            throw new RoeiaPayException((string) $msg);
        }
        return $decoded;
    }

    public static function getJson(string $url, array $headers = []): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RoeiaPayException('تعذر تهيئة اتصال HTTP');
        }
        $allHeaders = array_merge(['Accept: application/json'], $headers);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $allHeaders,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false || $response === '') {
            throw new RoeiaPayException('فشل الاتصال ببوابة الدفع: ' . $error);
        }
        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            throw new RoeiaPayException('رد غير صالح من بوابة الدفع (HTTP ' . $httpCode . ')');
        }
        if ($httpCode >= 400) {
            $msg = $decoded['message'] ?? $decoded['error'] ?? ('خطأ من بوابة الدفع (HTTP ' . $httpCode . ')');
            throw new RoeiaPayException((string) $msg);
        }
        return $decoded;
    }
}
