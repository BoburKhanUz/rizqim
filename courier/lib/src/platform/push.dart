import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';

import '../app_config.dart';

/// Firebase settings, from `--dart-define` (docs/PHASE7_PLAN.md section 4: "Firebase: sozlamalar --dart-define
/// orqali; kalit yo'q bo'lsa push o'chiq, ilova ishlaydi"). The repository holds no key and no
/// `google-services.json`; the same four values are turned into Android string resources by
/// `android/app/build.gradle.kts`, so a push that arrives while the app is closed finds Firebase configured too.
class PushConfig {
  const PushConfig({
    this.appId = '',
    this.apiKey = '',
    this.senderId = '',
    this.projectId = '',
  });

  /// The values this build was made with.
  const PushConfig.fromEnvironment()
    : appId = AppConfig.firebaseAppId,
      apiKey = AppConfig.firebaseApiKey,
      senderId = AppConfig.firebaseSenderId,
      projectId = AppConfig.firebaseProjectId;

  final String appId;
  final String apiKey;
  final String senderId;
  final String projectId;

  /// All four are needed; with any of them missing push is off.
  bool get isConfigured =>
      appId.isNotEmpty &&
      apiKey.isNotEmpty &&
      senderId.isNotEmpty &&
      projectId.isNotEmpty;
}

/// A push as the app receives it: the `data` block and, when the server sent a `notification` block, its words.
class IncomingPush {
  const IncomingPush({
    required this.data,
    this.title,
    this.body,
    this.channelId,
  });

  final Map<String, String> data;
  final String? title;
  final String? body;

  /// `android.notification.channel_id` of the message, when it had one.
  final String? channelId;
}

/// Push as the Dart side needs it: whether it is on, this install's token for the server, the messages that arrive
/// while the app is in front, and the taps on the notifications the push library showed while it was not.
///
/// **No Dart background handler is ever registered** (`FirebaseMessaging.onBackgroundMessage` is called nowhere,
/// and the manifest switches that path off): a push never starts a Flutter engine. With the app in the background
/// or closed, the push library itself shows the server's `notification` block on the channel the server names.
abstract class PushService {
  /// [FirebasePush] when [config] is complete, otherwise [DisabledPush]: nothing of Firebase is touched then.
  factory PushService.fromConfig(PushConfig config) =>
      config.isConfigured ? FirebasePush(config) : const DisabledPush();

  /// False: this build has no Firebase settings, or Firebase failed to start.
  bool get enabled;

  /// Starts Firebase. Never throws: a failure only leaves push off.
  Future<void> start();

  /// This install's FCM registration token; `null` when push is off or Firebase gave none in time. Never throws.
  Future<String?> token();

  /// A new token whenever Firebase replaces it while the app runs.
  Stream<String> get tokenChanges;

  /// Messages that arrive while the app is in front (the push library shows nothing for them).
  Stream<IncomingPush> get foreground;

  /// The message of a notification tapped while the app was in the background.
  Stream<IncomingPush> get opened;

  /// The message of the notification whose tap started the app from closed; `null` otherwise. Answers once.
  Future<IncomingPush?> initial();
}

/// Push is off: the build has no Firebase settings. The app works; offers reach the courier through the live channel
/// and polling while the app is open (docs/PHASE7_PLAN.md X2).
class DisabledPush implements PushService {
  const DisabledPush();

  @override
  bool get enabled => false;

  @override
  Future<void> start() async {}

  @override
  Future<String?> token() async => null;

  @override
  Stream<String> get tokenChanges => const Stream<String>.empty();

  @override
  Stream<IncomingPush> get foreground => const Stream<IncomingPush>.empty();

  @override
  Stream<IncomingPush> get opened => const Stream<IncomingPush>.empty();

  @override
  Future<IncomingPush?> initial() async => null;
}

class FirebasePush implements PushService {
  FirebasePush(this.config, {this.startTimeout = const Duration(seconds: 5)});

  final PushConfig config;

  /// How long [start] and [token] wait for Firebase.
  final Duration startTimeout;
  bool _started = false;

  @override
  bool get enabled => _started;

  @override
  Future<void> start() async {
    if (_started) return;
    try {
      // main() waits for this before the first screen: a start that never answers must not hold the app
      await Firebase.initializeApp(
        options: FirebaseOptions(
          apiKey: config.apiKey,
          appId: config.appId,
          messagingSenderId: config.senderId,
          projectId: config.projectId,
        ),
      ).timeout(startTimeout);
      _started = true;
    } on Object {
      // Wrong settings, no Play services, no answer in time: push stays off, the app goes on
      _started = false;
    }
  }

  @override
  Future<String?> token() async {
    if (!_started) return null;
    try {
      // The server's sender addresses a device by its FCM registration token (`devices.push_token`,
      // `PUT /devices/{uuid}/push-token`). The plugin marks getToken() deprecated in favour of installation ids,
      // which the server does not use (PLATFORM_NOTES.md, "Token").
      // ignore: deprecated_member_use
      final String? token = await FirebaseMessaging.instance.getToken().timeout(
        startTimeout,
      );
      return token == null || token.isEmpty ? null : token;
    } on Object {
      return null;
    }
  }

  @override
  Stream<String> get tokenChanges {
    if (!_started) return const Stream<String>.empty();
    try {
      // The stream of the same registration token (see token())
      // ignore: deprecated_member_use
      return FirebaseMessaging.instance.onTokenRefresh;
    } on Object {
      return const Stream<String>.empty();
    }
  }

  @override
  Stream<IncomingPush> get foreground {
    if (!_started) return const Stream<IncomingPush>.empty();
    return FirebaseMessaging.onMessage.map(_incoming);
  }

  @override
  Stream<IncomingPush> get opened {
    if (!_started) return const Stream<IncomingPush>.empty();
    return FirebaseMessaging.onMessageOpenedApp.map(_incoming);
  }

  @override
  Future<IncomingPush?> initial() async {
    if (!_started) return null;
    try {
      final RemoteMessage? message = await FirebaseMessaging.instance
          .getInitialMessage()
          .timeout(startTimeout);
      return message == null ? null : _incoming(message);
    } on Object {
      return null;
    }
  }

  static IncomingPush _incoming(RemoteMessage message) => IncomingPush(
    data: <String, String>{
      for (final MapEntry<String, dynamic> e in message.data.entries)
        if (e.value != null) e.key: '${e.value}',
    },
    title: message.notification?.title,
    body: message.notification?.body,
    channelId: message.notification?.android?.channelId,
  );
}

/// [PushService] for tests: the test sends messages, taps and token changes.
class FakePush implements PushService {
  bool on = true;
  String? currentToken;

  /// The message of the notification whose tap started the app.
  IncomingPush? initialMessage;

  final StreamController<String> _tokens = StreamController<String>.broadcast();
  final StreamController<IncomingPush> _foreground =
      StreamController<IncomingPush>.broadcast();
  final StreamController<IncomingPush> _opened =
      StreamController<IncomingPush>.broadcast();

  /// A push arrives while the app is in front.
  void receive(IncomingPush push) => _foreground.add(push);

  /// The person taps a notification the push library showed.
  void open(IncomingPush push) => _opened.add(push);

  /// Firebase replaces the token while the app runs.
  void rotate(String token) {
    currentToken = token;
    _tokens.add(token);
  }

  @override
  bool get enabled => on;

  @override
  Future<void> start() async {}

  @override
  Future<String?> token() async => on ? currentToken : null;

  @override
  Stream<String> get tokenChanges => _tokens.stream;

  @override
  Stream<IncomingPush> get foreground => _foreground.stream;

  @override
  Stream<IncomingPush> get opened => _opened.stream;

  @override
  Future<IncomingPush?> initial() async {
    final IncomingPush? message = initialMessage;
    initialMessage = null;
    return message;
  }
}
