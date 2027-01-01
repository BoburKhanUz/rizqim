/// Quantities and sums as the server sends them: decimal strings, counted in whole millionths (what the stock ledger
/// keeps), so 6 × 0.8 is 4.8 and nothing is lost on the way. The panel's `stockphoto/decimal.ts`, number for number.
abstract final class Decimals {
  static const int _places = 6;
  static final BigInt _one = BigInt.from(1000000);
  static final BigInt _thousand = BigInt.from(1000);
  static final RegExp _number = RegExp(r'^(\d+)(?:\.(\d*))?$');

  /// `null` for nothing and for what is no number ("12." is one: it is being typed).
  static BigInt? parse(String? text) {
    final RegExpMatch? m = _number.firstMatch(text ?? '');
    if (m == null) return null;
    final String rest = (m.group(2) ?? '').padRight(_places, '0');
    return BigInt.parse(m.group(1)!) * _one +
        BigInt.parse(rest.substring(0, _places));
  }

  /// "4.8", "50": no zeros at the end.
  static String show(BigInt value) {
    final String rest = (value % _one)
        .toString()
        .padLeft(_places, '0')
        .replaceFirst(RegExp(r'0+$'), '');
    return '${value ~/ _one}${rest.isEmpty ? '' : '.$rest'}';
  }

  static BigInt _half(BigInt value, BigInt by) =>
      (value + by ~/ BigInt.two) ~/ by;

  static String? times(String? a, String? b) {
    final BigInt? x = parse(a);
    final BigInt? y = parse(b);
    return x == null || y == null ? null : show(_half(x * y, _one));
  }

  static String? over(String? a, String? b) {
    final BigInt? x = parse(a);
    final BigInt? y = parse(b);
    return x == null || y == null || y == BigInt.zero
        ? null
        : show(_half(x * _one, y));
  }

  static bool isMore(String? text) =>
      (parse(text) ?? BigInt.zero) > BigInt.zero;

  static bool same(String? a, String? b) => parse(a) == parse(b);

  /// "120000.00" as a person would write it.
  static String? tidy(String? value) =>
      isMore(value) ? show(parse(value)!) : value;

  /// To the gram, for reading.
  static String short(String value) =>
      isMore(value) ? show(_half(parse(value)!, _thousand) * _thousand) : value;

  /// As many digits before the comma as the server takes: of a quantity, and of so'm.
  static const int _quantityDigits = 9;
  static const int _moneyDigits = 12;

  /// "25.000", "1.530.000": thousands set apart by a dot or a comma, in groups of three.
  static final RegExp _grouped = RegExp(
    r'^[1-9]\d{0,2}(?:([.,])\d{3})(?:\1\d{3})*$',
  );

  /// What was typed as a decimal string: a comma or a dot, spaces left out; digits beyond the last decimal are not
  /// taken ([decimals]: 3 for a quantity, 2 for so'm). A separator with three digits after it, where only two decimals
  /// are possible, groups thousands: "25.000" so'm is twenty-five thousand. After more than three digits it does not:
  /// "120 000,505" is no hundred and twenty million.
  static String? typed(String raw, {int decimals = 3}) {
    final bool money = decimals == 2;
    final String text = raw.replaceAll(RegExp(r'[^\d.,]'), '');
    final int tail = text.lastIndexOf(RegExp('[.,]'));
    final String head = tail < 0 ? '' : text.substring(0, tail);
    final String groups = !money
        ? ''
        : _grouped.hasMatch(text)
        ? text
        : _grouped.hasMatch(head)
        ? head
        : '';
    final List<String> parts = text.split(RegExp('[.,]'));
    String whole = groups.isEmpty
        ? parts.first
        : groups.replaceAll(RegExp(r'\D'), '');
    whole = _cut(
      whole,
      money ? _moneyDigits : _quantityDigits,
    ).replaceFirst(RegExp(r'^0+(?=\d)'), '');
    if (groups == text || parts.length == 1) {
      return whole.isEmpty ? null : whole;
    }
    final String rest = groups.isEmpty
        ? parts.skip(1).join()
        : text.substring(tail + 1);
    return '${whole.isEmpty ? '0' : whole}.${_cut(rest, decimals)}';
  }

  static String _cut(String text, int length) =>
      text.length > length ? text.substring(0, length) : text;
}
