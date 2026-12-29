/// Money of the contract (`"85000.00"`, signed) as whole tiyin: sums are never made with doubles.
library;

final RegExp _decimal = RegExp(r'^\s*([+-]?)(\d{1,15})(?:\.(\d*))?\s*$');

/// What cannot be read is 0.
int tiyinOf(String? amount) {
  final RegExpMatch? m = _decimal.firstMatch(amount ?? '');
  if (m == null) return 0;
  final int size =
      int.parse(m.group(2)!) * 100 +
      int.parse('${m.group(3) ?? ''}00'.substring(0, 2));
  return m.group(1) == '-' ? -size : size;
}

/// Back to the contract's form.
String amountOf(int tiyin) {
  final int size = tiyin.abs();
  return '${tiyin < 0 ? '-' : ''}${size ~/ 100}.${'${size % 100}'.padLeft(2, '0')}';
}
