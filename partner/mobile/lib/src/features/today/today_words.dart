import 'package:rizqim_core/rizqim_core.dart';

import '../../l10n/l10n.dart';

/// The server's decimal string to the tiyin, grouped, with the currency: "2 975 000 so'm", "100 000,01 so'm". The
/// panel shows the same sum, so nothing is rounded here (`Money` would). What cannot be read is shown as it came.
String exactMoney(AppL10n tr, String amount) {
  final RegExpMatch? m = RegExp(r'^(-?\d{1,15})(?:\.(\d+))?$')
      .firstMatch(amount);
  if (m == null) return amount;
  final RzLocale locale = RzLocale.parse(tr.language.code);
  final String whole = Money(int.parse(m.group(1)!)).format(locale);
  final String fraction = m.group(2) ?? '';
  if (!fraction.contains(RegExp('[1-9]'))) return whole;
  // In front of the currency
  final int at = whole.lastIndexOf(nbsp);
  final String point = locale == RzLocale.en ? '.' : ',';
  return '${whole.substring(0, at)}$point$fraction${whole.substring(at)}';
}

/// "38 soniya", "3 daqiqa 10 soniya".
String answerTimeWord(AppL10n tr, Duration time) {
  final int minutes = time.inMinutes;
  final int seconds = time.inSeconds % 60;
  return <String>[
    if (minutes > 0) tr.t('today.minutes', <String, Object?>{'n': minutes}),
    if (seconds > 0 || minutes == 0)
      tr.t('today.seconds', <String, Object?>{'n': seconds}),
  ].join(' ');
}

/// "15.01" of the server's `2027-01-15`.
String todayDayWord(String day) {
  final List<String> parts = day.split('-');
  return parts.length == 3 ? '${parts[2]}.${parts[1]}' : day;
}
