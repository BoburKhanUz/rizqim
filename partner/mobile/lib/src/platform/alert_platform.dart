import 'package:flutter/services.dart';
import 'package:partner_data/partner_data.dart';
import 'package:permission_handler/permission_handler.dart' as ph;

/// One notification channel as the system holds it (the user may have changed it in the settings).
class AlertChannelState {
  const AlertChannelState({
    this.exists = false,
    this.importance,
    this.sound = false,
    this.ownSound = false,
    this.vibration = false,
    this.lockscreen,
    this.bypassDnd = false,
  });

  /// `IMPORTANCE_DEFAULT`: from here on a channel interrupts and makes its sound.
  static const int ringingImportance = 3;

  factory AlertChannelState.of(Object? map) {
    if (map is! Map) return const AlertChannelState();
    return AlertChannelState(
      exists: map['exists'] == true,
      importance: map['importance'] as int?,
      sound: map['sound'] == true,
      ownSound: map['ownSound'] == true,
      vibration: map['vibration'] == true,
      lockscreen: map['lockscreen'] as int?,
      bypassDnd: map['bypassDnd'] == true,
    );
  }

  final bool exists;

  /// `NotificationManager.IMPORTANCE_*`: 0 blocked, 2 low, 3 default, 4 high.
  final int? importance;
  final bool sound;

  /// The sound is still the app's own ring (not another one picked in the settings).
  final bool ownSound;
  final bool vibration;
  final int? lockscreen;
  final bool bypassDnd;

  /// The channel can still interrupt: it exists and is at least of default importance.
  bool get audible => exists && (importance ?? 0) >= ringingImportance && sound;

  bool get blocked => exists && importance == 0;
}

/// What the phone says about everything an alert depends on. Read natively in one call.
class AlertStatus {
  const AlertStatus({
    this.known = false,
    this.notificationsEnabled = false,
    this.interruptionFilter = 0,
    this.dnd = false,
    this.alarm = const AlertChannelState(),
    this.plain = const AlertChannelState(),
    this.service = const AlertChannelState(),
    this.info = const AlertChannelState(),
    this.path = 'alarm',
    this.v2Mode = 'auto',
    this.v2 = false,
    this.dndCheck = true,
    this.alarmVolume = 0,
    this.alarmVolumeMax = 0,
    this.notificationVolume = 0,
    this.ringerMode = 2,
    this.manufacturer = '',
    this.model = '',
    this.sdk = 0,
    this.release = '',
    this.batteryUnrestricted = false,
    this.powerSave = false,
    this.fieldTest = false,
  });

  factory AlertStatus.of(Object? map) {
    if (map is! Map) return const AlertStatus();
    final Object? channels = map['channels'];
    AlertChannelState channel(String name) =>
        AlertChannelState.of(channels is Map ? channels[name] : null);
    String text(String key) => map[key] is String ? map[key] as String : '';
    int number(String key) => map[key] is int ? map[key] as int : 0;
    return AlertStatus(
      known: true,
      notificationsEnabled: map['notificationsEnabled'] == true,
      interruptionFilter: number('interruptionFilter'),
      dnd: map['dnd'] == true,
      alarm: channel('alarm'),
      plain: channel('plain'),
      service: channel('service'),
      info: channel('info'),
      path: text('path') == 'plain' ? 'plain' : 'alarm',
      v2Mode: const <String>{'on', 'off'}.contains(text('v2Mode'))
          ? text('v2Mode')
          : 'auto',
      v2: map['v2'] == true,
      dndCheck: map['dndCheck'] != false,
      alarmVolume: number('alarmVolume'),
      alarmVolumeMax: number('alarmVolumeMax'),
      notificationVolume: number('notificationVolume'),
      ringerMode: map['ringerMode'] is int ? map['ringerMode'] as int : 2,
      manufacturer: text('manufacturer'),
      model: text('model'),
      sdk: number('sdk'),
      release: text('release'),
      batteryUnrestricted: map['batteryUnrestricted'] == true,
      powerSave: map['powerSave'] == true,
      fieldTest: map['fieldTest'] == true,
    );
  }

  /// The same state with some fields changed (the fake platform, tests).
  AlertStatus copyWith({
    bool? notificationsEnabled,
    AlertChannelState? alarm,
    AlertChannelState? plain,
    AlertChannelState? service,
    String? path,
    String? v2Mode,
    bool? v2,
    bool? dndCheck,
    bool? fieldTest,
  }) => AlertStatus(
    known: known,
    notificationsEnabled: notificationsEnabled ?? this.notificationsEnabled,
    interruptionFilter: interruptionFilter,
    dnd: dnd,
    alarm: alarm ?? this.alarm,
    plain: plain ?? this.plain,
    service: service ?? this.service,
    info: info,
    path: path ?? this.path,
    v2Mode: v2Mode ?? this.v2Mode,
    v2: v2 ?? this.v2,
    dndCheck: dndCheck ?? this.dndCheck,
    alarmVolume: alarmVolume,
    alarmVolumeMax: alarmVolumeMax,
    notificationVolume: notificationVolume,
    ringerMode: ringerMode,
    manufacturer: manufacturer,
    model: model,
    sdk: sdk,
    release: release,
    batteryUnrestricted: batteryUnrestricted,
    powerSave: powerSave,
    fieldTest: fieldTest ?? this.fieldTest,
  );

  /// False: the platform did not answer (a test, another OS); every other field is then a default.
  final bool known;
  final bool notificationsEnabled;

  /// `NotificationManager.INTERRUPTION_FILTER_*`: 1 all, 2 priority, 3 none, 4 alarms, 0 unknown.
  final int interruptionFilter;
  final bool dnd;
  final AlertChannelState alarm;
  final AlertChannelState plain;
  final AlertChannelState service;
  final AlertChannelState info;

  /// `alarm` or `plain`: the sound channel alerts ring on.
  final String path;

  /// `auto` (by the model list), `on`, `off`.
  final String v2Mode;

  /// Whether the fallback service is in use on this phone.
  final bool v2;

  /// The app's own Do Not Disturb rule (always on outside the field test).
  final bool dndCheck;
  final int alarmVolume;
  final int alarmVolumeMax;
  final int notificationVolume;

  /// 0 silent, 1 vibrate, 2 normal.
  final int ringerMode;
  final String manufacturer;
  final String model;
  final int sdk;
  final String release;
  final bool batteryUnrestricted;
  final bool powerSave;

  /// The build is labelled `field-test`: the Kotlin side reads the three switches ([path], [v2Mode], [dndCheck]).
  /// In every other build they are the product's values whatever was stored.
  final bool fieldTest;

  /// The channel alerts ring on with the current settings.
  AlertChannelState get ringChannel =>
      v2 ? service : (path == 'plain' ? plain : alarm);

  /// The alarm can ring on this phone: notifications are on and the channel alerts ring on still interrupts
  /// (default importance or more) and, for V1, still has a sound. A channel that was lowered or lost its sound
  /// shows the alert and stays silent: that is `false`. V2's channel has no sound by design (the player makes
  /// it). What `channel_enabled` of the receipts call reports.
  bool get canRing {
    if (!notificationsEnabled) return false;
    final AlertChannelState channel = ringChannel;
    if (!channel.exists ||
        (channel.importance ?? 0) < AlertChannelState.ringingImportance) {
      return false;
    }
    return v2 || channel.sound;
  }
}

/// The alert a tapped notification was about. Ids only.
class OpenedAlert {
  const OpenedAlert({
    required this.alertId,
    this.event = '',
    this.orderUuid = '',
  });

  static OpenedAlert? of(Object? map) {
    if (map is! Map || map['alertId'] is! String) return null;
    return OpenedAlert(
      alertId: map['alertId'] as String,
      event: map['event'] is String ? map['event'] as String : '',
      orderUuid: map['orderUuid'] is String ? map['orderUuid'] as String : '',
    );
  }

  final String alertId;
  final String event;
  final String orderUuid;
}

/// The Dart side's door to the Kotlin alert module (`android/.../alert/AlertChannel.kt`). The module rings without
/// Dart; this is for what a screen needs: the phone's state, the receipt journal, the settings of the field test.
/// No method throws: a platform that does not answer gives the empty answer.
abstract class AlertPlatform {
  Future<AlertStatus> status();

  /// Field test settings: the sound path, the fallback service, the app's own Do Not Disturb rule. Only a build
  /// labelled `field-test` stores them; every other build ignores the call and any stored value.
  Future<void> setMode({String? path, String? v2, bool? dndCheck});

  /// The phone's clocks now (wall clock, count since boot, the start's number); `null` when the platform does not
  /// answer. For correcting receipt times against the server's (`TimeFix`); the app's own clock is not used.
  Future<PhoneClock?> clock();

  /// The server the app talks to, said at every start: the phone forgets the alerts it saw of another server (an
  /// alert id means nothing there).
  Future<void> setServer(String server);

  /// Sign-in and sign-out: the phone forgets every alert it saw or stopped.
  Future<void> forget();

  /// Tells Kotlin that the open app rings by itself, so a notification must stay quiet while the app is on screen.
  /// Wave H0 never sets it: there is no in-app ring yet, and a quiet notification with nothing ringing would be a
  /// missed order.
  Future<void> setInAppRinger(bool value);

  /// The receipt journal, as written (`partner_data`'s `ReceiptJournal.parse` reads it).
  Future<String> receipts();
  Future<void> clearReceipts();

  /// Drops the first [count] lines (the ones the server has taken).
  Future<void> dropReceipts(int count);

  /// "Ovozni o'chirish": this alert stays silent on this phone, also for repeats already on their way.
  Future<void> mute(String alertId);

  /// Hands a push payload to the phone's own alert code after [delay], as if it had arrived. Journalled as `local`.
  Future<void> simulate(Map<String, String> data, {Duration delay});

  /// The system's share sheet with [text]; `false` when nothing could be opened.
  Future<bool> share(String text, {String? subject});

  /// The system page of a channel (`alarm`, `plain`, `service`, `info`) or of the app's notifications.
  Future<bool> openNotificationSettings([String? channel]);
  Future<bool> openBatterySettings();

  /// Asks for the notification permission (Android 13+); the answer is whether notifications are allowed.
  Future<bool> requestNotifications();

  /// The alert of the notification that opened the app, once.
  Future<OpenedAlert?> takeOpened();
}

class MethodChannelAlertPlatform implements AlertPlatform {
  const MethodChannelAlertPlatform();

  static const MethodChannel _channel = MethodChannel(
    'uz.rizqim.partner/alert',
  );

  Future<T?> _call<T>(String method, [Object? arguments]) async {
    try {
      return await _channel.invokeMethod<T>(method, arguments);
    } on PlatformException {
      return null;
    } on MissingPluginException {
      return null;
    }
  }

  @override
  Future<AlertStatus> status() async =>
      AlertStatus.of(await _call<Object?>('status'));

  @override
  Future<void> setMode({String? path, String? v2, bool? dndCheck}) =>
      _call<void>('setMode', <String, Object?>{
        'path': ?path,
        'v2': ?v2,
        'dndCheck': ?dndCheck,
      });

  @override
  Future<PhoneClock?> clock() async =>
      PhoneClock.of(await _call<Object?>('clock'));

  @override
  Future<void> setServer(String server) =>
      _call<void>('setServer', <String, Object?>{'server': server});

  @override
  Future<void> forget() => _call<void>('forget');

  @override
  Future<void> setInAppRinger(bool value) =>
      _call<void>('setInAppRinger', value);

  @override
  Future<String> receipts() async => await _call<String>('receipts') ?? '';

  @override
  Future<void> clearReceipts() => _call<void>('clearReceipts');

  @override
  Future<void> dropReceipts(int count) =>
      _call<void>('dropReceipts', <String, Object?>{'count': count});

  @override
  Future<void> mute(String alertId) =>
      _call<void>('mute', <String, Object?>{'alertId': alertId});

  @override
  Future<void> simulate(
    Map<String, String> data, {
    Duration delay = Duration.zero,
  }) => _call<void>('simulate', <String, Object?>{
    'data': data,
    'delayMs': delay.inMilliseconds,
  });

  @override
  Future<bool> share(String text, {String? subject}) async =>
      await _call<bool>('share', <String, Object?>{
        'text': text,
        'subject': ?subject,
      }) ??
      false;

  @override
  Future<bool> openNotificationSettings([String? channel]) async =>
      await _call<bool>('openNotificationSettings', <String, Object?>{
        'channel': ?channel,
      }) ??
      false;

  @override
  Future<bool> openBatterySettings() async =>
      await _call<bool>('openBatterySettings') ?? false;

  @override
  Future<bool> requestNotifications() async {
    try {
      return (await ph.Permission.notification.request()).isGranted;
    } on PlatformException {
      return false;
    } on MissingPluginException {
      return false;
    }
  }

  @override
  Future<OpenedAlert?> takeOpened() async =>
      OpenedAlert.of(await _call<Object?>('takeOpened'));
}
