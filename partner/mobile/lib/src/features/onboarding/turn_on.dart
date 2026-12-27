import '../../platform/alert_platform.dart';
import '../alert/alarm_desk.dart';

/// Helps the person to switch the alarm on: the permission is asked for first, then the system's own page is opened,
/// that of the app's notifications or of the alarm's channel. The server hears of the result.
Future<void> turnAlarmOn(AlertPlatform phone, AlarmDesk desk) async {
  final AlertStatus status = desk.status;
  if (!status.notificationsEnabled) {
    if (!await phone.requestNotifications()) {
      await phone.openNotificationSettings();
    }
  } else {
    await phone.openNotificationSettings(status.v2 ? 'service' : status.path);
  }
  await desk.send();
}
