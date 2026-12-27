import 'package:flutter/widgets.dart';
import 'package:rizqim_api/rizqim_api.dart';

import 'app_config.dart';
import 'l10n/l10n.dart';
import 'platform/location_tracker.dart';
import 'platform/permissions.dart';
import 'platform/push.dart';

/// The app's outside dependencies (DI): tests give fakes. Screens take them from `CourierScope.of(context)`.
///
/// Wave K0-A holds what the scaffold needs. The data layer (`courier_data`: store, action queue, live channel) is
/// added by K1-A1 and wired here by K1-A2.
class CourierServices {
  CourierServices({
    required this.client,
    required this.tracker,
    required this.permissions,
    required this.push,
    LanguageController? language,
    this.clock = DateTime.now,
    this.pollInterval = AppConfig.pollInterval,
    this.livePollInterval = AppConfig.livePollInterval,
    this.fieldTestUrl,
  }) : language = language ?? LanguageController();

  final RizqimClient client;

  /// The location service (Kotlin on Android).
  final LocationTracker tracker;
  final AppPermissions permissions;

  /// Push; off when the build has no Firebase settings.
  final PushService push;
  final LanguageController language;
  final DateTime Function() clock;
  final Duration pollInterval;
  final Duration livePollInterval;

  /// The field test's health address; `null`: [AppConfig.fieldTestHealthUrl].
  final String? fieldTestUrl;

  AuthSession get auth => client.auth;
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
