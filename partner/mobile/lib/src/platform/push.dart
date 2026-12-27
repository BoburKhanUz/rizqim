import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';

import '../app_config.dart';

/// Firebase settings, from `--dart-define` (docs/PHASE8_PLAN.md section 3: no key and no `google-services.json` in
/// the repository; without the values push is off and the app works). The same four values are turned into Android
/// string resources by `android/app/build.gradle.kts`: an alert that arrives while the app is closed is handled by
/// Kotlin alone (`android/.../alert/AlertMessagingService.kt`) and finds Firebase configured there.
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

/// Push as the Dart side needs it: whether it is on, and this install's token for the server. Receiving an alert is
/// not here at all: that is Kotlin's work, and **no Dart background handler is ever registered**
/// (`FirebaseMessaging.onBackgroundMessage` is not called anywhere; test/app_test.dart checks it), so a push never
/// starts a Flutter engine.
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

  /// A new token whenever Firebase replaces it (the server must be told).
  Stream<String> get tokenChanges;
}

/// Push is off: the build has no Firebase settings.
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
}

class FirebasePush implements PushService {
  FirebasePush(this.config, {this.timeout = const Duration(seconds: 5)});

  final PushConfig config;

  /// How long [start] and [token] wait for Firebase.
  final Duration timeout;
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
      ).timeout(timeout);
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
      // The server's sender addresses a device by its FCM registration token (`devices.push_token`). The plugin
      // marks getToken() deprecated in favour of installation ids, which the server does not use.
      // ignore: deprecated_member_use
      final String? token = await FirebaseMessaging.instance.getToken().timeout(
        timeout,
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
}

/// A token as it may be shown on a screen or in a shared result: enough to tell two installs apart, not enough to
/// send to.
String shortToken(String? token) {
  if (token == null || token.isEmpty) return '-';
  if (token.length <= 16) return '${token.substring(0, 2)}…';
  return '${token.substring(0, 8)}…${token.substring(token.length - 4)}';
}
