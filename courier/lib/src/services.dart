import 'package:courier_data/courier_data.dart';
import 'package:flutter/foundation.dart' show defaultTargetPlatform;
import 'package:flutter/widgets.dart';
import 'package:rizqim_api/rizqim_api.dart' hide NamedRef;

import 'app_config.dart';
import 'l10n/l10n.dart';
import 'platform/links.dart';
import 'platform/location_tracker.dart';
import 'platform/permissions.dart';
import 'platform/push.dart';
import 'shell/device_identity.dart';
import 'shell/session_controller.dart';
import 'shell/tabs.dart';

/// The app's outside dependencies (DI): tests give fakes. Screens take them from `CourierScope.of(context)`.
///
/// The data layer (`courier_data`) is behind [session]: the store exists once the journal is open, and a screen behind
/// the sign-in reads it with [store].
class CourierServices {
  CourierServices({
    required this.client,
    required this.tracker,
    required this.permissions,
    required this.push,
    required SecureKeyValueStore memory,
    required Future<CourierStore> Function(String Function() deviceUuid)
    openStore,
    void Function(Object error, StackTrace? stack)? onError,
    LanguageController? language,
    this.clock = DateTime.now,
    this.pollInterval = AppConfig.pollInterval,
    this.livePollInterval = AppConfig.livePollInterval,
    this.fieldTestUrl,
    this.launcher = const UrlLauncherLinks(),
  }) : language = language ?? LanguageController(),
       session = SessionController(
         auth: client.auth,
         openStore: () => openStore(() => client.auth.user?.deviceUuid ?? ''),
         memory: memory,
         device: DeviceIdentity(
           type: PhoneLoginDevice.courier,
           key: 'rizqim.device.v1',
           memory: memory,
           platform: defaultTargetPlatform.name,
           appVersion: AppConfig.fullVersion,
         ),
         clock: clock,
         onError: onError,
       );

  final RizqimClient client;

  /// The location service (Kotlin on Android).
  final LocationTracker tracker;
  final AppPermissions permissions;

  /// The field test is taking the location service for itself or giving it back: the shift keeps its hands off it.
  final ValueNotifier<bool> fieldTestBusy = ValueNotifier<bool>(false);

  /// Push; off when the build has no Firebase settings.
  final PushService push;
  final LanguageController language;

  /// Who is at work on this phone: signing in and out, and the store behind it.
  final SessionController session;

  /// The shell's tab on screen (`openTab`).
  final ValueNotifier<String> tab = ValueNotifier<String>(homeTab);

  /// The tab every session starts on.
  static String get homeTab => shellTabs.first.route;
  final DateTime Function() clock;
  final Duration pollInterval;
  final Duration livePollInterval;

  /// The field test's health address; `null`: [AppConfig.fieldTestHealthUrl].
  final String? fieldTestUrl;

  /// Opens the address of a new version (calls and routes go through `CourierPlatform.links`).
  final LinkLauncher launcher;

  AuthSession get auth => client.auth;

  /// The data layer, for the screens behind the sign-in (there is none before the journal is open).
  CourierStore get store => session.store!;
}

/// Hands [CourierServices] down the tree.
class CourierScope extends InheritedWidget {
  const CourierScope({super.key, required this.services, required super.child});

  final CourierServices services;

  static CourierServices of(BuildContext context) {
    final CourierScope? scope = context
        .dependOnInheritedWidgetOfExactType<CourierScope>();
    assert(scope != null, 'no CourierScope above this widget');
    return scope!.services;
  }

  @override
  bool updateShouldNotify(CourierScope oldWidget) =>
      oldWidget.services != services;
}
