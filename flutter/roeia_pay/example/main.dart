import 'package:flutter/material.dart';
import 'package:roeia_pay/roeia_pay.dart';

void main() => runApp(const MyApp());

class MyApp extends StatelessWidget {
  const MyApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'رؤية باي — مثال',
      home: Scaffold(
        appBar: AppBar(title: const Text('رؤية باي — مثال')),
        body: Center(
          child: ElevatedButton(
            onPressed: () async {
              final pay = RoeiaPay(gateway: 'paymob', mock: true);
              final payment = await pay.create(250, 'EGP',
                  orderId: 'ORD-1001',
                  customer: {'name': 'أحمد محمد'});
              // في التطبيق الحقيقي: افتح payment.redirectUrl في WebView
              // ثم تحقق بعد العودة:
              final verified = await pay.verify(payment.id);
              debugPrint('الدفع: ${verified.status} — ${verified.id}');
            },
            child: const Text('ادفع 250 جنيه (تجريبي)'),
          ),
        ),
      ),
    );
  }
}
