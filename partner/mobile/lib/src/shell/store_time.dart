import '../l10n/l10n.dart';

/// A moment on the store's own clock, whatever the phone's time zone is: every store of the platform is in Uzbekistan
/// (UTC+5, no summer time). Another zone of the bootstrap is shown in the phone's time.
DateTime storeTime(DateTime moment, String timezone) =>
    timezone == 'Asia/Tashkent' || timezone == 'Asia/Samarkand'
    ? moment.toUtc().add(_uzbekistan)
    : moment.toLocal();

/// The moment when the store's clock shows this day and hour.
DateTime storeMoment(int year, int month, int day, int hour, String timezone) =>
    timezone == 'Asia/Tashkent' || timezone == 'Asia/Samarkand'
    ? DateTime.utc(year, month, day, hour).subtract(_uzbekistan)
    : DateTime(year, month, day, hour).toUtc();

const Duration _uzbekistan = Duration(hours: 5);

/// "18:30" today, otherwise with the day: "16.01, 07:00".
String momentLabel(
  AppL10n tr,
  DateTime moment, {
  required DateTime now,
  required String timezone,
}) {
  final DateTime at = storeTime(moment, timezone);
  final DateTime today = storeTime(now, timezone);
  final String time = '${_two(at.hour)}:${_two(at.minute)}';
  return at.year == today.year && at.month == today.month && at.day == today.day
      ? time
      : tr.t('common.dayTime', <String, Object?>{
          'day': dayLabel(at),
          'time': time,
        });
}

/// "16.01".
String dayLabel(DateTime day) => '${_two(day.day)}.${_two(day.month)}';

String _two(int n) => n.toString().padLeft(2, '0');
