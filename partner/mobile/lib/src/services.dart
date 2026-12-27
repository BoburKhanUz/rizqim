import 'package:flutter/widgets.dart';
import 'package:partner_data/partner_data.dart';

import 'l10n/l10n.dart';
import 'platform/alert_platform.dart';
import 'platform/push.dart';
import 'platform/token_sync.dart';

/// The app's outside dependencies (DI): tests give fakes. Screens take them from `PartnerScope.of(context)`.
///
/// Wave H0-A holds what the frame and the field test need. The data layer of H1-A1 (orders, the store, the action
/// queue, the live channel) is added to `partner_data` and wired here by H1-A2.
class PartnerServices {
  PartnerServices({
    required this.server,
    required this.alerts,
    required this.push,
    LanguageController? language,
    this.clock = DateTime.now,
    this.buildName = '',
    this.fieldTest = false,
    this.serverName = 'fake',
  }) : language = language ?? LanguageController(),
       tokens = TokenSync(server: server, push: push);

  /// The server, real or made up on the phone ([PartnerServer.isFake]).
  final PartnerServer server;

  /// The Kotlin alert module (channels, the receipt journal, the phone's state).
  final AlertPlatform alerts;

  /// Push; off when the build has no Firebase settings.
  final PushService push;

  /// Keeps the server's copy of the push token true: at every start, on resume, on Firebase's event.
  final TokenSync tokens;
  final LanguageController language;
  final DateTime Function() clock;

  /// What the shared result names the build with (`AppConfig.buildName`).
  final String buildName;

  /// The build is labelled `field-test` (`AppConfig.fieldTest`): the three switches of the field test and the
  /// button that shares the full push token exist. In every other build they do not.
  final bool fieldTest;

  /// The server's name for the phone's memory of alerts (`AppConfig.serverName`): `fake` with no server.
  final String serverName;
}

/// Hands [PartnerServices] down the tree.
class PartnerScope extends InheritedWidget {
  const PartnerScope({super.key, required this.services, required super.child});

  final PartnerServices services;

  static PartnerServices of(BuildContext context) {
    final PartnerScope? scope = context
        .dependOnInheritedWidgetOfExactType<PartnerScope>();
    assert(scope != null, 'no PartnerScope above this widget');
    return scope!.services;
  }

  @override
  bool updateShouldNotify(PartnerScope oldWidget) =>
      oldWidget.services != services;
}
