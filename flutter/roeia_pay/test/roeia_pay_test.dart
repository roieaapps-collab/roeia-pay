import 'package:flutter_test/flutter_test.dart';
import 'package:roeia_pay/roeia_pay.dart';

void main() {
  group('RoeiaPay — وضع Mock', () {
    test('إنشاء دفعة pending لكل بوابة', () async {
      for (final gw in RoeiaPay.supportedGateways) {
        final pay = RoeiaPay(gateway: gw, mock: true);
        final p = await pay.create(100, gw == 'myfatoorah' ? 'KWD' : 'SAR',
            orderId: 'ORD-TEST-$gw');
        expect(p.status, 'pending');
        expect(p.gateway, gw);
        expect(p.redirectUrl, isNotNull);
      }
    });

    test('التحقق يرجع paid في Mock', () async {
      final pay = RoeiaPay(gateway: 'paymob', mock: true);
      final p = await pay.create(100, 'EGP', orderId: 'ORD-1');
      final verified = await pay.verify(p.id);
      expect(verified.isPaid, true);
    });

    test('الاسترداد يرجع refunded في Mock', () async {
      final pay = RoeiaPay(gateway: 'moyasar', mock: true);
      final r = await pay.refund('moyasar_mock_1', 99);
      expect(r.isRefunded, true);
    });

    test('تبديل البوابة بنفس الكائن', () async {
      final pay = RoeiaPay(gateway: 'paymob', mock: true);
      pay.useGateway('tap');
      expect(pay.gatewayName, 'tap');
    });

    test('مبلغ صفر مرفوض', () async {
      final pay = RoeiaPay(gateway: 'paymob', mock: true);
      expect(() => pay.create(0, 'EGP', orderId: 'ORD-1'),
          throwsA(isA<RoeiaPayException>()));
    });

    test('بوابة غير مدعومة مرفوضة', () {
      expect(() => RoeiaPay(gateway: 'unknown_gateway'),
          throwsA(isA<RoeiaPayException>()));
    });

    test('عملة غير مدعومة مرفوضة', () async {
      final pay = RoeiaPay(gateway: 'paymob', mock: true);
      expect(() => pay.create(100, 'XXX', orderId: 'ORD-1'),
          throwsA(isA<RoeiaPayException>()));
    });
  });
}
