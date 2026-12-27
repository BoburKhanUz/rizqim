import 'dart:async';
import 'dart:convert';

import 'package:flutter_local_notifications/flutter_local_notifications.dart';

/// A notification channel the app creates. Sound, importance and vibration of a channel cannot be changed by the
/// app once it exists, so an id carries a version: a new sound is a new id.
class ChannelSpec {
  const ChannelSpec({
    required this.id,
    required this.nameKey,
    required this.descriptionKey,
    this.ring,
  });

  final String id;

  /// Text keys of the name and the description the person sees in the system settings.
  final String nameKey;
  final String descriptionKey;

  /// Name of a sound in `res/raw` (without extension). With it the channel is the ringing one: high importance,
  /// that sound on the alarm stream, vibration. Without it: default importance, the phone's default sound.
  final String? ring;
}

/// A channel as the system has it now (the person can change it in the settings at any time).
class ChannelState {
  const ChannelState({required this.importance, required this.hasSound});

  /// `NotificationManager.IMPORTANCE_*`: 0 none (blocked), 1 min, 2 low, 3 default, 4 high.
  final int importance;
  final bool hasSound;
}

/// One notification the app posts itself.
class Notice {
  const Notice({
    required this.tag,
    required this.channelId,
    required this.title,
    required this.body,
    this.payload = const <String, String>{},
    this.timeout,
  });

  /// The same tag replaces the notification on screen.
  final String tag;
  final String channelId;
  final String title;
  final String body;

  /// Comes back when the notification is tapped.
  final Map<String, String> payload;

  /// The system removes the notification after this long.
  final Duration? timeout;
}

/// A notification that is on screen, whoever posted it (the app or the push library).
class ActiveNotice {
  const ActiveNotice({required this.id, this.tag, this.channelId});

  final int id;
  final String? tag;
  final String? channelId;
}

/// Channels, the app's own notifications and their taps. Reading methods answer `null` when the phone cannot be
/// read; posting and cancelling never throw.
abstract class AppNotifications {
  /// Connects the tap callback. Safe to call again.
  Future<void> start();

  /// Creates [channels] (an existing id only gets its name and description renewed).
  Future<void> ensureChannels(
    List<ChannelSpec> channels,
    String Function(String key) text,
  );

  /// Whether the app may post notifications at all.
  Future<bool?> enabled();

  /// The channel [id]; `null` when it does not exist. Throws when the phone cannot be read.
  Future<ChannelState?> channel(String id);

  Future<void> show(Notice notice);

  Future<List<ActiveNotice>> listActive();

  Future<void> cancel(ActiveNotice notice);

  /// Payloads of the app's own notifications as they are tapped.
  Stream<Map<String, String>> get taps;

  /// The payload of the notification whose tap started the app; `null` otherwise.
  Future<Map<String, String>?> launchTap();
}

/// [AppNotifications] with `flutter_local_notifications` (Android).
class LocalNotifications implements AppNotifications {
  LocalNotifications({required this.icon});

  /// Name of the small icon in `res/drawable`.
  final String icon;

  /// The push library posts with id 0 and a tag; the app does the same, so either replaces the other.
  static const int noticeId = 0;

  final FlutterLocalNotificationsPlugin _plugin =
      FlutterLocalNotificationsPlugin();
  final StreamController<Map<String, String>> _taps =
      StreamController<Map<String, String>>.broadcast();
  final Map<String, ChannelSpec> _specs = <String, ChannelSpec>{};
  String Function(String key) _text = (String key) => key;
  bool _started = false;

  AndroidFlutterLocalNotificationsPlugin? get _android => _plugin
      .resolvePlatformSpecificImplementation<
        AndroidFlutterLocalNotificationsPlugin
      >();

  @override
  Future<void> start() async {
    if (_started) return;
    try {
      await _plugin.initialize(
        settings: InitializationSettings(
          android: AndroidInitializationSettings(icon),
        ),
        onDidReceiveNotificationResponse: (NotificationResponse response) {
          final Map<String, String>? payload = _decode(response.payload);
          if (payload != null) _taps.add(payload);
        },
      );
      _started = true;
    } on Object {
      // no plugin (a test, another platform): nothing is posted, nothing breaks
    }
  }

  AndroidNotificationChannel _channel(ChannelSpec spec) {
    final String? ring = spec.ring;
    return AndroidNotificationChannel(
      spec.id,
      _text(spec.nameKey),
      description: _text(spec.descriptionKey),
      importance: ring == null ? Importance.defaultImportance : Importance.high,
      sound: ring == null ? null : RawResourceAndroidNotificationSound(ring),
      audioAttributesUsage: ring == null
          ? AudioAttributesUsage.notification
          : AudioAttributesUsage.alarm,
    );
  }

  @override
  Future<void> ensureChannels(
    List<ChannelSpec> channels,
    String Function(String key) text,
  ) async {
    _text = text;
    for (final ChannelSpec spec in channels) {
      _specs[spec.id] = spec;
      try {
        await _android?.createNotificationChannel(_channel(spec));
      } on Object {
        // tried again at the next start
      }
    }
  }

  @override
  Future<bool?> enabled() async {
    try {
      return await _android?.areNotificationsEnabled();
    } on Object {
      return null;
    }
  }

  @override
  Future<ChannelState?> channel(String id) async {
    final AndroidFlutterLocalNotificationsPlugin? android = _android;
    if (android == null) throw StateError('no notification platform');
    final List<AndroidNotificationChannel> all =
        await android.getNotificationChannels() ??
        const <AndroidNotificationChannel>[];
    for (final AndroidNotificationChannel channel in all) {
      if (channel.id == id) {
        return ChannelState(
          importance: channel.importance.value,
          hasSound: channel.playSound,
        );
      }
    }
    return null;
  }

  @override
  Future<void> show(Notice notice) async {
    final ChannelSpec? spec = _specs[notice.channelId];
    if (spec == null) return;
    final AndroidNotificationChannel channel = _channel(spec);
    try {
      await _plugin.show(
        id: noticeId,
        title: notice.title,
        body: notice.body,
        payload: jsonEncode(notice.payload),
        notificationDetails: NotificationDetails(
          android: AndroidNotificationDetails(
            channel.id,
            channel.name,
            channelDescription: channel.description,
            importance: channel.importance,
            priority: spec.ring == null
                ? Priority.defaultPriority
                : Priority.high,
            sound: channel.sound,
            audioAttributesUsage: channel.audioAttributesUsage,
            category: spec.ring == null
                ? AndroidNotificationCategory.status
                : AndroidNotificationCategory.alarm,
            // the texts carry an order number and a branch name only, never a person's data
            visibility: NotificationVisibility.public,
            tag: notice.tag,
            timeoutAfter: notice.timeout?.inMilliseconds,
            icon: icon,
          ),
        ),
      );
    } on Object {
      // not shown; the app's screens still show the event
    }
  }

  @override
  Future<List<ActiveNotice>> listActive() async {
    try {
      return <ActiveNotice>[
        for (final ActiveNotification n
            in await _plugin.getActiveNotifications())
          if (n.id != null)
            ActiveNotice(id: n.id!, tag: n.tag, channelId: n.channelId),
      ];
    } on Object {
      return const <ActiveNotice>[];
    }
  }

  @override
  Future<void> cancel(ActiveNotice notice) async {
    try {
      await _plugin.cancel(id: notice.id, tag: notice.tag);
    } on Object {
      // stays on screen until the person swipes it
    }
  }

  @override
  Stream<Map<String, String>> get taps => _taps.stream;

  @override
  Future<Map<String, String>?> launchTap() async {
    try {
      final NotificationAppLaunchDetails? details = await _plugin
          .getNotificationAppLaunchDetails();
      if (details == null || !details.didNotificationLaunchApp) return null;
      return _decode(details.notificationResponse?.payload);
    } on Object {
      return null;
    }
  }

  static Map<String, String>? _decode(String? payload) {
    if (payload == null || payload.isEmpty) return null;
    try {
      final Object? json = jsonDecode(payload);
      if (json is! Map) return null;
      return <String, String>{
        for (final MapEntry<Object?, Object?> e in json.entries)
          if (e.key is String && e.value is String)
            e.key! as String: e.value! as String,
      };
    } on FormatException {
      return null;
    }
  }
}

/// [AppNotifications] for tests: channels and the app switch are set by the test; what was shown is kept by tag.
class FakeNotifications implements AppNotifications {
  /// The channels as the system has them.
  final Map<String, ChannelState> channels = <String, ChannelState>{};

  /// Channels the app asked to create, in order, and the names it gave them.
  final List<ChannelSpec> created = <ChannelSpec>[];
  final Map<String, String> createdNames = <String, String>{};

  bool? appEnabled = true;

  /// Every read and every post throws.
  bool fail = false;

  /// On screen now, by tag.
  final Map<String, Notice> active = <String, Notice>{};

  /// Everything ever shown, in order.
  final List<Notice> shown = <Notice>[];

  /// The payload of the notification whose tap started the app.
  Map<String, String>? launchPayload;

  final StreamController<Map<String, String>> _taps =
      StreamController<Map<String, String>>.broadcast();

  /// The person taps a notification the app posted.
  void tap(Map<String, String> payload) => _taps.add(payload);

  @override
  Future<void> start() async {}

  @override
  Future<void> ensureChannels(
    List<ChannelSpec> specs,
    String Function(String key) text,
  ) async {
    for (final ChannelSpec spec in specs) {
      created.add(spec);
      createdNames[spec.id] = text(spec.nameKey);
      // the system keeps an existing channel as the person left it
      channels.putIfAbsent(
        spec.id,
        () =>
            ChannelState(importance: spec.ring == null ? 3 : 4, hasSound: true),
      );
    }
  }

  @override
  Future<bool?> enabled() async => fail ? null : appEnabled;

  @override
  Future<ChannelState?> channel(String id) async {
    if (fail) throw StateError('unreadable');
    return channels[id];
  }

  @override
  Future<void> show(Notice notice) async {
    if (fail) return;
    shown.add(notice);
    active[notice.tag] = notice;
  }

  @override
  Future<List<ActiveNotice>> listActive() async => <ActiveNotice>[
    for (final Notice notice in active.values)
      ActiveNotice(id: 0, tag: notice.tag, channelId: notice.channelId),
  ];

  @override
  Future<void> cancel(ActiveNotice notice) async {
    active.remove(notice.tag);
  }

  @override
  Stream<Map<String, String>> get taps => _taps.stream;

  @override
  Future<Map<String, String>?> launchTap() async => launchPayload;
}
