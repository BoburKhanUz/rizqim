import 'package:flutter/services.dart';

/// What the phone lets through of a sound, read without any permission.
class SoundState {
  const SoundState({
    this.interruptionFilter,
    this.alarmVolume,
    this.alarmVolumeMax,
  });

  /// `NotificationManager.getCurrentInterruptionFilter()`: 1 all, 2 priority only, 3 nothing, 4 alarms only;
  /// 0 or `null`: unknown.
  final int? interruptionFilter;

  /// Volume of the alarm stream, the one a ringing channel with the alarm usage plays on.
  final int? alarmVolume;
  final int? alarmVolumeMax;

  /// Do Not Disturb in a form that silences an alarm-usage notification: "priority only" (the phone's exceptions
  /// decide, and they cannot be read) or "nothing". "Alarms only" lets an alarm through; unknown counts as off.
  bool get doNotDisturb => interruptionFilter == 2 || interruptionFilter == 3;

  bool get alarmSilent => alarmVolume != null && alarmVolume! <= 0;
}

/// System pages and states that no plugin of the app gives: the battery exception, the notification pages, the
/// interruption filter, whether location is approximate only. Never throws.
abstract class DeviceSettings {
  /// Whether the app is exempt from battery optimisation; `null` when the phone does not say.
  Future<bool?> batteryExempt();

  /// The system's battery optimisation list (the app's own page as the fallback).
  Future<bool> openBatterySettings();

  /// The switch of location for the whole phone.
  Future<bool> openLocationSettings();

  /// The maker's list of apps that may start by themselves; the app's own page where there is none.
  Future<bool> openAutostartSettings();

  /// The notification page of [channelId], or of the whole app when it is `null`.
  Future<bool> openNotificationSettings({String? channelId});

  Future<SoundState> soundState();

  /// Location is granted, but only the approximate one (Android 12+).
  Future<bool> locationApproximate();

  /// Whether the system has a dialog for the notification permission (Android 13+). Before that notifications are
  /// on from the start, and a person who switched them off can only switch them on in the settings.
  Future<bool> notificationDialog();
}

/// The looping ring of an offer shown while the app is in front (the notification's own sound plays only when a
/// notification is posted). Plays the same sound file as the ringing channel, on the alarm stream.
abstract class OfferRinger {
  /// Starts (or keeps) the ring; it ends by itself after [max]. False when it could not start.
  Future<bool> start({Duration max = const Duration(seconds: 180)});

  Future<void> stop();
}

/// Keeps the screen out of screenshots, screen recordings and the list of recent apps (Android's `FLAG_SECURE`).
abstract class ScreenSecurity {
  /// Never throws.
  Future<void> secureScreen({required bool on});
}

/// [DeviceSettings], [OfferRinger] and [ScreenSecurity] over a method channel of the app's own Kotlin code.
class MethodChannelDevice
    implements DeviceSettings, OfferRinger, ScreenSecurity {
  MethodChannelDevice(String channel) : _channel = MethodChannel(channel);

  final MethodChannel _channel;

  Future<T?> _call<T>(String method, [Object? arguments]) async {
    try {
      return await _channel.invokeMethod<T>(method, arguments);
    } on Object {
      // no such channel (a test, another platform) or a failing call: the caller gets "unknown"
      return null;
    }
  }

  @override
  Future<bool?> batteryExempt() => _call<bool>('batteryExempt');

  @override
  Future<bool> openBatterySettings() async =>
      await _call<bool>('openBatterySettings') ?? false;

  @override
  Future<bool> openLocationSettings() async =>
      await _call<bool>('openLocationSettings') ?? false;

  @override
  Future<bool> openAutostartSettings() async =>
      await _call<bool>('openAutostartSettings') ?? false;

  @override
  Future<bool> openNotificationSettings({String? channelId}) async =>
      await _call<bool>('openNotificationSettings', <String, Object?>{
        'channelId': channelId,
      }) ??
      false;

  @override
  Future<SoundState> soundState() async {
    final Map<Object?, Object?>? raw = await _call<Map<Object?, Object?>>(
      'soundState',
    );
    int? number(String key) => raw?[key] is int ? raw![key]! as int : null;
    return SoundState(
      interruptionFilter: number('interruptionFilter'),
      alarmVolume: number('alarmVolume'),
      alarmVolumeMax: number('alarmVolumeMax'),
    );
  }

  @override
  Future<bool> locationApproximate() async =>
      await _call<bool>('locationApproximate') ?? false;

  @override
  Future<bool> notificationDialog() async =>
      await _call<bool>('notificationDialog') ?? true;

  @override
  Future<bool> start({Duration max = const Duration(seconds: 180)}) async =>
      await _call<bool>('ringStart', <String, Object?>{
        'maxMs': max.inMilliseconds,
      }) ??
      false;

  @override
  Future<void> stop() => _call<void>('ringStop');

  @override
  Future<void> secureScreen({required bool on}) =>
      _call<void>('secureScreen', <String, Object?>{'on': on});
}

/// [DeviceSettings], [OfferRinger] and [ScreenSecurity] for tests: states are set by the test, calls are counted.
class FakeDeviceSettings
    implements DeviceSettings, OfferRinger, ScreenSecurity {
  FakeDeviceSettings({
    this.batteryUnrestricted = true,
    this.approximate = false,
    bool notificationDialog = true,
    this.sound = const SoundState(
      interruptionFilter: 1,
      alarmVolume: 5,
      alarmVolumeMax: 7,
    ),
  }) : hasNotificationDialog = notificationDialog;

  /// `null`: the phone does not say.
  bool? batteryUnrestricted;
  bool approximate;

  /// False: Android 12 and older.
  bool hasNotificationDialog;
  SoundState sound;

  /// No system page opens.
  bool noPages = false;

  int batterySettingsOpened = 0;
  int notificationSettingsOpened = 0;
  int locationSettingsOpened = 0;
  int autostartSettingsOpened = 0;

  /// The channel of the last notification page opened; `null`: the app's page.
  String? lastChannelOpened;
  bool ringing = false;
  int ringStarts = 0;

  /// The screen is kept out of screenshots now; every change of it, in order.
  bool get secured => secureCalls.lastOrNull ?? false;
  final List<bool> secureCalls = <bool>[];
  Duration? lastRingMax;

  @override
  Future<bool?> batteryExempt() async => batteryUnrestricted;

  @override
  Future<bool> openBatterySettings() async {
    batterySettingsOpened++;
    return !noPages;
  }

  @override
  Future<bool> openLocationSettings() async {
    locationSettingsOpened++;
    return !noPages;
  }

  @override
  Future<bool> openAutostartSettings() async {
    autostartSettingsOpened++;
    return !noPages;
  }

  @override
  Future<bool> openNotificationSettings({String? channelId}) async {
    notificationSettingsOpened++;
    lastChannelOpened = channelId;
    return !noPages;
  }

  @override
  Future<SoundState> soundState() async => sound;

  @override
  Future<bool> locationApproximate() async => approximate;

  @override
  Future<bool> notificationDialog() async => hasNotificationDialog;

  @override
  Future<bool> start({Duration max = const Duration(seconds: 180)}) async {
    ringStarts++;
    lastRingMax = max;
    return ringing = true;
  }

  @override
  Future<void> stop() async {
    ringing = false;
  }

  @override
  Future<void> secureScreen({required bool on}) async => secureCalls.add(on);
}
