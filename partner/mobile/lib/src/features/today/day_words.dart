import 'package:rizqim_core/rizqim_core.dart';

// Days written out in words, as the panel does it (partner/web/src/components/daystory/dayWords.ts):
// "30-dekabr, chorshanba" / "30 декабря, среда" / "Wednesday, December 30".

const List<String> _uzMonths = <String>[
  'yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', //
  'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr',
];
const List<String> _ruMonths = <String>[
  'января', 'февраля', 'марта', 'апреля', 'мая', 'июня', //
  'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря',
];
const List<String> _enMonths = <String>[
  'January', 'February', 'March', 'April', 'May', 'June', //
  'July', 'August', 'September', 'October', 'November', 'December',
];

// From Monday, as DateTime.weekday
const List<String> _uzDays = <String>[
  'dushanba', 'seshanba', 'chorshanba', 'payshanba', 'juma', 'shanba', //
  'yakshanba',
];
const List<String> _enDays = <String>[
  'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', //
  'Sunday',
];

/// [name]; "с(о) …" and "в(о) …", each also with "the last one".
typedef _RuDay = ({
  String name,
  String withDay,
  String withLast,
  String onDay,
  String onLast,
});
const List<_RuDay> _ruDays = <_RuDay>[
  (
    name: 'понедельник',
    withDay: 'с понедельником',
    withLast: 'с прошлым понедельником',
    onDay: 'в понедельник',
    onLast: 'в прошлый понедельник',
  ),
  (
    name: 'вторник',
    withDay: 'со вторником',
    withLast: 'с прошлым вторником',
    onDay: 'во вторник',
    onLast: 'в прошлый вторник',
  ),
  (
    name: 'среда',
    withDay: 'со средой',
    withLast: 'с прошлой средой',
    onDay: 'в среду',
    onLast: 'в прошлую среду',
  ),
  (
    name: 'четверг',
    withDay: 'с четвергом',
    withLast: 'с прошлым четвергом',
    onDay: 'в четверг',
    onLast: 'в прошлый четверг',
  ),
  (
    name: 'пятница',
    withDay: 'с пятницей',
    withLast: 'с прошлой пятницей',
    onDay: 'в пятницу',
    onLast: 'в прошлую пятницу',
  ),
  (
    name: 'суббота',
    withDay: 'с субботой',
    withLast: 'с прошлой субботой',
    onDay: 'в субботу',
    onLast: 'в прошлую субботу',
  ),
  (
    name: 'воскресенье',
    withDay: 'с воскресеньем',
    withLast: 'с прошлым воскресеньем',
    onDay: 'в воскресенье',
    onLast: 'в прошлое воскресенье',
  ),
];

/// Midnight UTC: a day of the store has no zone here.
DateTime _dateOf(String day) => DateTime.parse('${day}T00:00:00Z');

String _dayAndMonth(DateTime d, RzLocale locale) => switch (locale) {
  RzLocale.uz => '${d.day}-${_uzMonths[d.month - 1]}',
  RzLocale.ru => '${d.day} ${_ruMonths[d.month - 1]}',
  RzLocale.en => '${_enMonths[d.month - 1]} ${d.day}',
};

/// [day]: `YYYY-MM-DD`.
String dayInWords(String day, RzLocale locale) {
  final DateTime d = _dateOf(day);
  final String date = _dayAndMonth(d, locale);
  return switch (locale) {
    RzLocale.uz => '$date, ${_uzDays[d.weekday - 1]}',
    RzLocale.ru => '$date, ${_ruDays[d.weekday - 1].name}',
    RzLocale.en => '${_enDays[d.weekday - 1]}, $date',
  };
}

/// [base], the day [day] is compared with, as the sentences need it: [compared] "o'tgan chorshanbaga nisbatan", [when]
/// "O'tgan chorshanba". A week back it is "the last Wednesday"; farther it has its date.
({String compared, String when}) baseInWords(
  String day,
  String base,
  RzLocale locale,
) {
  final DateTime d = _dateOf(base);
  final bool lastWeek = _dateOf(day).difference(d).inDays == 7;
  switch (locale) {
    case RzLocale.uz:
      final String name = lastWeek
          ? "o'tgan ${_uzDays[d.weekday - 1]}"
          : dayInWords(base, locale);
      return (
        compared: '${name}ga nisbatan',
        when: _upperFirst(lastWeek ? name : '$name kuni'),
      );
    case RzLocale.ru:
      final _RuDay words = _ruDays[d.weekday - 1];
      final String date = _dayAndMonth(d, locale);
      return (
        compared:
            'по сравнению '
            '${lastWeek ? words.withLast : '${words.withDay}, $date'}',
        when: _upperFirst(lastWeek ? words.onLast : '${words.onDay}, $date,'),
      );
    case RzLocale.en:
      final String name = lastWeek
          ? 'the ${_enDays[d.weekday - 1]} before'
          : dayInWords(base, locale);
      return (
        compared: 'compared with $name',
        when: _upperFirst(lastWeek ? name : 'on $name,'),
      );
  }
}

String _upperFirst(String s) => '${s[0].toUpperCase()}${s.substring(1)}';
