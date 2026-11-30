import 'dart:convert';
import 'package:crypto/crypto.dart';
import 'package:http/http.dart' as http;
import 'exceptions.dart';
import 'payment.dart';

/// رؤية باي — عميل Flutter.
///
/// ```dart
/// final pay = RoeiaPay(
///   gateway: 'paymob',
///   mode: 'sandbox',
///   mock: true, // دفع وهمي للتجربة
///   config: {'paymob': {'api_key': '...'}},
/// );
/// final payment = await pay.create(250, 'EGP', orderId: 'ORD-1001');
/// // افتح payment.redirectUrl في WebView ثم تحقق:
/// final paid = await pay.verify(payment.id);
/// ```
class RoeiaPay {
  static const supportedGateways = [
    'paymob', 'fawry', 'moyasar', 'hyperpay', 'tap', 'paytabs',
    'stripe', 'myfatoorah', 'checkout',
  ];
  static const supportedCurrencies = [
    'EGP', 'SAR', 'USD', 'KWD', 'AED', 'QAR', 'BHD',
  ];

  String _gateway;
  final String mode;
  final bool mock;
  final Map<String, Map<String, dynamic>> config;

  RoeiaPay({
    String gateway = 'paymob',
    this.mode = 'sandbox',
    this.mock = false,
    Map<String, Map<String, dynamic>>? config,
  })  : _gateway = gateway.toLowerCase(),
        config = config ?? {} {
    if (!supportedGateways.contains(_gateway)) {
      throw RoeiaPayException(
          'بوابة غير مدعومة: $_gateway — المدعوم: ${supportedGateways.join(', ')}');
    }
  }

  String get gatewayName => _gateway;
  bool get isMock => mock;

  /// تغيير البوابة بنفس الكائن.
  RoeiaPay useGateway(String name) {
    final g = name.toLowerCase();
    if (!supportedGateways.contains(g)) {
      throw RoeiaPayException('بوابة غير مدعومة: $name');
    }
    _gateway = g;
    return this;
  }

  Map<String, dynamic> _gwConfig() => config[_gateway] ?? {};

  void _requireKeys(List<String> keys) {
    final c = _gwConfig();
    for (final k in keys) {
      if (c[k] == null || (c[k] as String).isEmpty) {
        throw RoeiaPayException(
            '$_gateway: الإعداد \'$k\' ناقص. ضعه في الإعدادات أو فعّل وضع Mock.');
      }
    }
  }

  String _mockId(String orderId) {
    var h = 0;
    for (final c in orderId.codeUnits) {
      h = (h * 31 + c) & 0x7fffffff;
    }
    return '${_gateway}_mock_${h.toRadixString(16).padLeft(8, '0')}';
  }

  Future<Map<String, dynamic>> _postJson(
      String url, Map<String, dynamic> body,
      {Map<String, String>? headers}) async {
    final res = await http
        .post(Uri.parse(url),
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              ...?headers,
            },
            body: jsonEncode(body))
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw RoeiaPayException(
          (decoded['message'] ?? decoded['error'] ?? 'خطأ (HTTP ${res.statusCode})')
              .toString());
    }
    return decoded;
  }

  Future<Map<String, dynamic>> _postForm(
      String url, Map<String, String> body,
      {Map<String, String>? headers}) async {
    final res = await http
        .post(Uri.parse(url),
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded',
              'Accept': 'application/json',
              ...?headers,
            },
            body: body)
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      final err = decoded['error'];
      throw RoeiaPayException(
          (err is Map ? err['message'] : decoded['message'] ?? err ?? 'خطأ (HTTP ${res.statusCode})')
              .toString());
    }
    return decoded;
  }

  Future<Map<String, dynamic>> _getJson(String url,
      {Map<String, String>? headers}) async {
    final res = await http
        .get(Uri.parse(url),
            headers: {'Accept': 'application/json', ...?headers})
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(res.body) as Map<String, dynamic>;
    if (res.statusCode >= 400) {
      throw RoeiaPayException(
          (decoded['message'] ?? decoded['error'] ?? 'خطأ (HTTP ${res.statusCode})')
              .toString());
    }
    return decoded;
  }

  /// إنشاء دفعة جديدة. ترجع دفعة بحالة pending ورابط دفع.
  Future<Payment> create(
    double amount,
    String currency, {
    required String orderId,
    String? description,
    String? returnUrl,
    String? callbackUrl,
    Map<String, dynamic>? customer,
    String? paymentMethod, // applepay | stcpay | mada (Moyasar / HyperPay)
  }) async {
    if (amount <= 0) {
      throw RoeiaPayException('المبلغ يجب أن يكون أكبر من صفر');
    }
    final cur = currency.toUpperCase();
    if (!supportedCurrencies.contains(cur)) {
      throw RoeiaPayException(
          'عملة غير مدعومة: $cur — المدعوم: ${supportedCurrencies.join(', ')}');
    }
    if (orderId.isEmpty) {
      throw RoeiaPayException('رقم الطلب (orderId) مطلوب');
    }
    if (mock) {
      return Payment(
        id: _mockId(orderId),
        gateway: _gateway,
        amount: amount,
        currency: cur,
        status: 'pending',
        redirectUrl:
            'https://pay.mock.roeia.com/checkout?order=${Uri.encodeComponent(orderId)}',
        orderId: orderId,
      );
    }
    return _createLive(amount, cur,
        orderId: orderId,
        description: description,
        returnUrl: returnUrl,
        callbackUrl: callbackUrl,
        customer: customer,
        paymentMethod: paymentMethod);
  }

  Future<Payment> _createLive(
    double amount,
    String cur, {
    required String orderId,
    String? description,
    String? returnUrl,
    String? callbackUrl,
    Map<String, dynamic>? customer,
    String? paymentMethod,
  }) async {
    final c = _gwConfig();
    final name = customer?['name'] ?? 'Customer';
    final email = customer?['email'] ?? 'customer@example.com';
    switch (_gateway) {
      case 'paymob':
        _requireKeys(['api_key', 'integration_id', 'iframe_id']);
        final auth = await _postJson(
            'https://accept.paymob.com/api/auth/tokens',
            {'api_key': c['api_key']});
        final token = auth['token'] as String;
        final order = await _postJson(
            'https://accept.paymob.com/api/ecommerce/orders',
            {
              'auth_token': token,
              'delivery_needed': false,
              'amount_cents': (amount * 100).round(),
              'currency': cur,
              'merchant_order_id': orderId,
            });
        final key = await _postJson(
            'https://accept.paymob.com/api/acceptance/payment_keys',
            {
              'auth_token': token,
              'amount_cents': (amount * 100).round(),
              'expiration': 3600,
              'order_id': order['id'],
              'currency': cur,
              'integration_id': c['integration_id'],
              'billing_data': {
                'first_name': name,
                'email': email,
                'phone_number': customer?['phone'] ?? '',
              },
            });
        return Payment(
            id: 'paymob_${order['id']}',
            gateway: 'paymob',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl:
                'https://accept.paymob.com/api/acceptance/iframes/${c['iframe_id']}?payment_token=${key['token']}',
            orderId: orderId);

      case 'fawry':
        _requireKeys(['merchant_code', 'security_key']);
        final profileId = customer?['profile_id'] ?? 'guest';
        final paymentMethod = customer?['payment_method'] ?? 'PayAtFawry';
        final amountStr = amount.toStringAsFixed(2);
        final sig = sha256
            .convert(utf8.encode(
                '${c['merchant_code']}$orderId$profileId$paymentMethod$amountStr${c['security_key']}'))
            .toString();
        final res = await _postJson(
            'https://atfawry.com/ECommerceWeb/Fawry/payments/charge',
            {
              'merchantCode': c['merchant_code'],
              'merchantRefNum': orderId,
              'customerProfileId': profileId,
              'customerName': name,
              'customerMobile': customer?['phone'] ?? '',
              'customerEmail': email,
              'paymentMethod': paymentMethod,
              'amount': double.parse(amountStr),
              'currencyCode': cur,
              'description': description ?? 'Order $orderId',
              'chargeItems': [
                {
                  'itemCode': orderId,
                  'description': description ?? 'Order',
                  'price': double.parse(amountStr),
                  'quantity': 1,
                }
              ],
              'signature': sig,
            });
        final ref =
            (res['referenceNumber'] ?? res['merchantRefNumber'] ?? orderId)
                .toString();
        return Payment(
            id: 'fawry_$ref',
            gateway: 'fawry',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl: res['paymentUrl'] as String?,
            orderId: orderId,
            raw: res);

      case 'moyasar':
        _requireKeys(['api_key']);
        final method = (paymentMethod ?? 'creditcard').toLowerCase();
        final sourceType = method == 'applepay' || method == 'apple_pay'
            ? 'applepay'
            : method == 'stcpay' || method == 'stc_pay'
                ? 'stcpay'
                : method == 'mada'
                    ? 'mada'
                    : 'creditcard';
        final res = await _postJson('https://api.moyasar.com/v1/payments',
            {
              'amount': (amount * 100).round(),
              'currency': cur,
              'description': description ?? 'Order $orderId',
              'callback_url': callbackUrl ?? returnUrl ?? '',
              'source': {'type': sourceType, 'name': name},
            },
            headers: {
              'Authorization':
                  'Basic ${base64Encode(utf8.encode('${c['api_key']}:'))}',
            });
        return Payment(
            id: 'moyasar_${res['id']}',
            gateway: 'moyasar',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl: res['source']?['transaction_url'] as String?,
            orderId: orderId,
            raw: res);

      case 'hyperpay':
        _requireKeys(['entity_id', 'access_token']);
        final base = mode == 'live'
            ? 'https://eu-prod.oppwa.com'
            : 'https://eu-test.oppwa.com';
        final brand = (paymentMethod ?? 'VISA').toUpperCase();
        final res = await _postJson('$base/v1/checkouts',
            {
              'entityId': c['entity_id'],
              'amount': amount.toStringAsFixed(2),
              'currency': cur,
              'paymentType': 'DB',
              'merchantTransactionId': orderId,
              'customer.email': email,
              'billing.street1': 'NA',
              'billing.city': 'Riyadh',
              'billing.state': 'Riyadh',
              'billing.country': cur == 'SAR' ? 'SA' : 'EG',
              'billing.postcode': '11564',
              'paymentBrand': brand == 'APPLEPAY' || brand == 'APPLE_PAY'
                  ? 'APPLEPAY'
                  : brand == 'MADA'
                      ? 'MADA'
                      : 'VISA',
            },
            headers: {
              'Authorization': 'Bearer ${c['access_token']}',
            });
        final checkoutId = res['id'] as String;
        return Payment(
            id: 'hyperpay_$checkoutId',
            gateway: 'hyperpay',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl: '$base/v1/paymentWidgets.js?checkoutId=$checkoutId',
            orderId: orderId,
            raw: res);

      case 'tap':
        _requireKeys(['secret_key']);
        final res = await _postJson('https://api.tap.company/v2/charges',
            {
              'amount': amount,
              'currency': cur,
              'threeDSecure': true,
              'save_card': false,
              'description': description ?? 'Order $orderId',
              'statement_descriptor': 'ROEIA',
              'metadata': {'order_id': orderId},
              'reference': {'transaction': orderId, 'order': orderId},
              'customer': {
                'first_name': name,
                'email': email,
                'phone': {
                  'country_code': '966',
                  'number': customer?['phone'] ?? '500000000',
                },
              },
              'source': {'id': 'src_all'},
              'redirect': {'url': returnUrl ?? ''},
            },
            headers: {'Authorization': 'Bearer ${c['secret_key']}'});
        return Payment(
            id: 'tap_${res['id']}',
            gateway: 'tap',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl: res['transaction']?['url'] as String?,
            orderId: orderId,
            raw: res);

      case 'paytabs':
        _requireKeys(['profile_id', 'server_key']);
        final res = await _postJson(
            'https://secure.paytabs.com/payment/request',
            {
              'profile_id': c['profile_id'],
              'tran_type': 'sale',
              'tran_class': 'ecom',
              'cart_id': orderId,
              'cart_currency': cur,
              'cart_amount': amount,
              'cart_description': description ?? 'Order $orderId',
              'paypage_lang': 'ar',
              'customer_details': {
                'name': name,
                'email': email,
                'phone': customer?['phone'] ?? '',
                'street1': 'NA',
                'city': 'Riyadh',
                'state': 'Riyadh',
                'country': cur == 'SAR' ? 'SA' : 'EG',
                'zip': '11564',
              },
              'return': returnUrl ?? '',
              'callback': callbackUrl ?? '',
            },
            headers: {'Authorization': '${c['server_key']}'});
        return Payment(
            id: 'paytabs_${res['tran_ref']}',
            gateway: 'paytabs',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl:
                res['redirect_url'] as String? ?? res['payment_url'] as String?,
            orderId: orderId,
            raw: res);

      case 'stripe':
        _requireKeys(['secret_key']);
        final res = await _postForm(
            'https://api.stripe.com/v1/checkout/sessions',
            {
              'mode': 'payment',
              'line_items[0][price_data][currency]': cur.toLowerCase(),
              'line_items[0][price_data][product_data][name]':
                  description ?? 'Order $orderId',
              'line_items[0][price_data][unit_amount]':
                  (amount * 100).round().toString(),
              'line_items[0][quantity]': '1',
              'success_url': returnUrl ?? '',
              'cancel_url': returnUrl ?? '',
              'metadata[order_id]': orderId,
            },
            headers: {
              'Authorization':
                  'Basic ${base64Encode(utf8.encode('${c['secret_key']}:'))}',
            });
        return Payment(
            id: 'stripe_${res['id']}',
            gateway: 'stripe',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl: res['url'] as String?,
            orderId: orderId,
            raw: res);

      case 'myfatoorah':
        _requireKeys(['api_key']);
        final base = mode == 'live'
            ? 'https://api.myfatoorah.com'
            : 'https://apitest.myfatoorah.com';
        final res = await _postJson('$base/v2/ExecutePayment',
            {
              'PaymentMethodId': 2,
              'CustomerName': name,
              'DisplayCurrencyIso': cur,
              'MobileCountryCode': '965',
              'CustomerMobile': customer?['phone'] ?? '50000000',
              'CustomerEmail': email,
              'InvoiceValue': amount,
              'CallBackUrl': callbackUrl ?? returnUrl ?? '',
              'ErrorUrl': returnUrl ?? '',
              'Language': 'ar',
              'CustomerReference': orderId,
            },
            headers: {'Authorization': 'Bearer ${c['api_key']}'});
        final invoiceId = res['Data']?['InvoiceId']?.toString() ?? '';
        return Payment(
            id: 'myfatoorah_$invoiceId',
            gateway: 'myfatoorah',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl: res['Data']?['PaymentURL'] as String?,
            orderId: orderId,
            raw: res);

      case 'checkout':
        _requireKeys(['secret_key']);
        // رمز البطاقة يأتي من Checkout Frames SDK في التطبيق — مرّره في customer['card_token']
        final cardToken = customer?['card_token'] as String?;
        if (cardToken == null || cardToken.isEmpty) {
          throw RoeiaPayException(
              'checkout: رمز البطاقة (card_token) مطلوب — يأتي من Checkout Frames SDK.');
        }
        final base = mode == 'live'
            ? 'https://api.checkout.com'
            : 'https://api.sandbox.checkout.com';
        final res = await _postJson('$base/payments',
            {
              'source': {'type': 'token', 'token': cardToken},
              'amount': (amount * 100).round(),
              'currency': cur,
              'reference': orderId,
              'success_url': returnUrl ?? '',
              'failure_url': returnUrl ?? '',
              'capture': true,
            },
            headers: {'Authorization': 'Bearer ${c['secret_key']}'});
        return Payment(
            id: 'checkout_${res['id']}',
            gateway: 'checkout',
            amount: amount,
            currency: cur,
            status: 'pending',
            redirectUrl: res['_links']?['redirect']?['href'] as String?,
            orderId: orderId,
            raw: res);
    }
    throw RoeiaPayException('بوابة غير مدعومة: $_gateway');
  }

  /// التحقق من حالة دفعة.
  Future<Payment> verify(String paymentId) async {
    if (paymentId.isEmpty) {
      throw RoeiaPayException('رقم الدفع مطلوب');
    }
    if (mock) {
      return Payment(
          id: paymentId,
          gateway: _gateway,
          amount: 0,
          currency: 'SAR',
          status: 'paid');
    }
    // التحقق الحي يختلف لكل بوابة؛ الأبسط والأدق هو التحقق عبر الـ Webhook
    // أو استدعاء نقطة التحقق الخاصة بالبوابة من السيرفر. هنا نستخدم
    // نقاط التحقق المباشرة للبوابات التي تدعمها.
    final c = _gwConfig();
    switch (_gateway) {
      case 'moyasar':
        _requireKeys(['api_key']);
        final res = await _getJson(
            'https://api.moyasar.com/v1/payments/${paymentId.replaceFirst('moyasar_', '')}',
            headers: {
              'Authorization':
                  'Basic ${base64Encode(utf8.encode('${c['api_key']}:'))}',
            });
        return Payment(
            id: paymentId,
            gateway: 'moyasar',
            amount: ((res['amount'] as num?) ?? 0) / 100,
            currency: res['currency'] as String? ?? 'SAR',
            status: res['status'] == 'paid' ? 'paid' : 'pending',
            raw: res);
      case 'tap':
        _requireKeys(['secret_key']);
        final res = await _getJson(
            'https://api.tap.company/v2/charges/${paymentId.replaceFirst('tap_', '')}',
            headers: {'Authorization': 'Bearer ${c['secret_key']}'});
        final st = (res['status'] as String? ?? '').toUpperCase();
        return Payment(
            id: paymentId,
            gateway: 'tap',
            amount: (res['amount'] as num?)?.toDouble() ?? 0,
            currency: res['currency'] as String? ?? 'SAR',
            status: st == 'CAPTURED'
                ? 'paid'
                : st == 'FAILED'
                    ? 'failed'
                    : 'pending',
            raw: res);
      case 'stripe':
        _requireKeys(['secret_key']);
        final res = await _getJson(
            'https://api.stripe.com/v1/checkout/sessions/${paymentId.replaceFirst('stripe_', '')}',
            headers: {
              'Authorization':
                  'Basic ${base64Encode(utf8.encode('${c['secret_key']}:'))}',
            });
        return Payment(
            id: paymentId,
            gateway: 'stripe',
            amount: ((res['amount_total'] as num?) ?? 0) / 100,
            currency: (res['currency'] as String? ?? 'usd').toUpperCase(),
            status: res['payment_status'] == 'paid' ? 'paid' : 'pending',
            raw: res);
      default:
        throw RoeiaPayException(
            'التحقق المباشر من $_gateway يتم عبر Webhook أو من السيرفر — راجع docs/webhook.md');
    }
  }

  /// استرداد دفعة (كلي أو جزئي).
  Future<Payment> refund(String paymentId, [double? amount]) async {
    if (paymentId.isEmpty) {
      throw RoeiaPayException('رقم الدفع مطلوب');
    }
    if (mock) {
      return Payment(
          id: paymentId,
          gateway: _gateway,
          amount: amount ?? 0,
          currency: 'SAR',
          status: 'refunded');
    }
    throw RoeiaPayException(
        'الاسترداد الحي لـ $_gateway يتم من السيرفر عبر نسخة PHP/Node — راجع docs/api-reference.md');
  }

  /// التحقق من Webhook — يتحقق من وجود الحقول الأساسية فقط.
  bool verifyWebhook(Map<String, dynamic> payload, String? signature) {
    return payload.containsKey('id') && signature != null;
  }
}
