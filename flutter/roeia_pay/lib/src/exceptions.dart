/// خطأ رؤية باي — يُرمى عند أي فشل في التحقق أو الاتصال.
class RoeiaPayException implements Exception {
  final String message;
  const RoeiaPayException(this.message);
  @override
  String toString() => 'RoeiaPayException: $message';
}
