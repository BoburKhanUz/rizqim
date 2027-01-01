import 'package:flutter/widgets.dart';
import 'package:partner_data/partner_data.dart';
import 'package:url_launcher/url_launcher.dart' as url;

import 'features/stock/photos/paper_photos.dart';
import 'l10n/l10n.dart';
import 'platform/alert_platform.dart';
import 'platform/push.dart';
import 'platform/token_sync.dart';
import 'shell/tabs.dart';

/// The app's outside dependencies (DI): tests give fakes. Screens take them from `PartnerScope.of(context)`.
///
/// [data] is what every screen behind the sign-in works with; [server] is the field test's (H0), over the same
/// client, so there is one sign-in on the phone.
class PartnerServices {
  PartnerServices({
    this._data,
    required this.server,
    required this.alerts,
    required this.push,
    LanguageController? language,
    this.clock = DateTime.now,
    this.buildName = '',
    this.fieldTest = false,
    this.serverName = 'fake',
    this.openLink = _open,
    PaperPhotos? photos,
  }) : language = language ?? LanguageController(),
       photos = photos ?? PaperPhotos(),
       tokens = TokenSync(server: server, push: push) {
    if (_data case final PartnerData data?) {
      this.photos.stock = data.stockPhotos;
    }
  }

  final PartnerData? _data;

  /// This build knows a server (`RIZQIM_API_URL`). Without one there is no sign-in: only the home page with the field
  /// test, on the server made up on the phone.
  bool get hasData => _data != null;

  /// The data layer: the session, the orders, the alarms. Every screen of the shell has it.
  PartnerData get data => _data!;

  /// The shell's section on screen, by its route (`shellTabs`; `openTab`).
  final ValueNotifier<String> tab = ValueNotifier<String>(homeTab);

  /// Somebody signed in by hand and the checks of the alarm were not offered yet (`SessionLink`, `AlarmController`).
  bool checksDue = false;

  /// The section every session starts on.
  static String get homeTab => shellTabs.first.route;

  /// The field test's server, real or made up on the phone ([PartnerServer.isFake]).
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

  /// The camera and the gallery for "Ombor".
  final PaperPhotos photos;

  /// Hands an address to the phone (the browser, the dialer); `false`: nothing opened it.
  final Future<bool> Function(Uri link) openLink;

  static Future<bool> _open(Uri link) =>
      url.launchUrl(link, mode: url.LaunchMode.externalApplication);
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
