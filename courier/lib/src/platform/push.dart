import 'package:firebase_core/firebase_core.dart';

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

/// Push for the courier. Wave K0-A gives the gate only: whether push is on, and a start that can never break the
/// app. Channels, the device's registration and its way to the server, taps and the offer sound are wave K1-A4.
///
/// The registration is left out here on purpose: firebase_messaging 17 deprecates `getToken()` in favour of
/// `register()` + `onRegistered` (a Firebase Installation ID instead of an FCM token), and which of the two the
/// server's sender takes is K1's decision, not the scaffold's.
abstract class PushService {
  /// [FirebasePush] when [config] is complete, otherwise [DisabledPush]: nothing of Firebase is touched then.
  factory PushService.fromConfig(PushConfig config) =>
      config.isConfigured ? FirebasePush(config) : const DisabledPush();

  /// False: this build has no Firebase settings, or Firebase failed to start.
  bool get enabled;

  /// Starts Firebase. Never throws: a failure only leaves push off.
  Future<void> start();
}

/// Push is off: the build has no Firebase settings. The app works; offers reach the courier through the live channel
/// and polling while the app is open (docs/PHASE7_PLAN.md X2).
class DisabledPush implements PushService {
  const DisabledPush();

  @override
  bool get enabled => false;

  @override
  Future<void> start() async {}
}

class FirebasePush implements PushService {
  FirebasePush(this.config, {this.startTimeout = const Duration(seconds: 5)});

  final PushConfig config;

  /// How long [start] waits for Firebase.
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
}
