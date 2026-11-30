/// نتيجة الدفع الموحدة — نفس الشكل في PHP و Node.js.
class Payment {
  final String id;
  final String gateway;
  final double amount;
  final String currency;
  final String status; // pending | paid | failed | refunded
  final String? redirectUrl;
  final String? orderId;
  final Map<String, dynamic> raw;

  const Payment({
    required this.id,
    required this.gateway,
    required this.amount,
    required this.currency,
    required this.status,
    this.redirectUrl,
    this.orderId,
    this.raw = const {},
  });

  bool get isPaid => status == 'paid';
  bool get isPending => status == 'pending';
  bool get isRefunded => status == 'refunded';

  Map<String, dynamic> toMap() => {
        'id': id,
        'gateway': gateway,
        'amount': amount,
        'currency': currency,
        'status': status,
        'redirect_url': redirectUrl,
        'order_id': orderId,
      };

  factory Payment.fromMap(Map<String, dynamic> map) => Payment(
        id: map['id'] as String,
        gateway: map['gateway'] as String,
        amount: (map['amount'] as num).toDouble(),
        currency: map['currency'] as String,
        status: map['status'] as String,
        redirectUrl: map['redirect_url'] as String?,
        orderId: map['order_id'] as String?,
        raw: Map<String, dynamic>.from(map['raw'] as Map? ?? {}),
      );
}
