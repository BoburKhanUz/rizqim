import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart' as url;

/// The apps a route can be opened in, in the order they are offered.
enum NavApp {
  yandexNavi('yandexnavi'),
  yandexMaps('yandexmaps'),
  dgis('dgis'),
  googleMaps('google.navigation'),

  /// Whatever app answers a `geo:` link.
  otherMap('geo'),

  /// The web map, in the browser (or in a maps app that takes over its links).
  browser('https');

  const NavApp(this.scheme);

  /// The link scheme the app answers. Each one is listed in the manifest's `<queries>`: without that Android 11+
  /// says "not installed" for all of them.
  final String scheme;
}

/// Where to go: a point when the order has one, and the address as written.
class NavTarget {
  const NavTarget({this.lat, this.lng, required this.address});

  final double? lat;
  final double? lng;
  final String address;

  /// Coordinates that are a place on Earth: both there, finite, in range, and not the 0,0 of an empty field.
  bool get hasPoint {
    final double? a = lat;
    final double? o = lng;
    if (a == null || o == null) return false;
    if (!a.isFinite || !o.isFinite) return false;
    if (a.abs() > 90 || o.abs() > 180) return false;
    return !(a == 0 && o == 0);
  }

  /// There is something to open: a point or some address text.
  bool get usable => hasPoint || address.trim().isNotEmpty;
}

/// Longest address put into a link.
const int _maxAddress = 200;

/// Six decimals (about 0.1 m), always with a dot and never with an exponent.
String _coordinate(double value) {
  final String text = value.toStringAsFixed(6);
  // "-0.000000" is still a number every app reads; keep the sign rule simple and predictable
  return text;
}

/// The address as one link component: control characters out, cut to [_maxAddress], then percent-encoded so that
/// nothing in it can end the parameter, start another one, or leave its path segment (`&`, `#`, `?`, `/`, `%`,
/// space and brackets all become `%XX`).
String _text(String address) {
  final String clean = address
      .replaceAll(RegExp(r'[\u0000-\u001F\u007F]'), ' ')
      .replaceAll(RegExp(r'\s+'), ' ')
      .trim();
  final String cut = clean.length > _maxAddress
      ? clean.substring(0, _maxAddress)
      : clean;
  return Uri.encodeComponent(cut)
      .replaceAll('(', '%28')
      .replaceAll(')', '%29')
      .replaceAll("'", '%27')
      .replaceAll('!', '%21')
      .replaceAll('*', '%2A');
}

/// The link that opens [target] in [app]: a route to the point when there is one, otherwise a search for the
/// address text. Formats: PLATFORM_NOTES.md, "Links".
Uri navUri(NavApp app, NavTarget target) {
  final bool point = target.hasPoint;
  final String lat = point ? _coordinate(target.lat!) : '';
  final String lng = point ? _coordinate(target.lng!) : '';
  final String text = _text(target.address);
  final String link = switch (app) {
    NavApp.yandexNavi =>
      point
          ? 'yandexnavi://build_route_on_map?lat_to=$lat&lon_to=$lng'
          : 'yandexnavi://map_search?text=$text',
    NavApp.yandexMaps =>
      point
          ? 'yandexmaps://maps.yandex.ru/?rtext=~$lat,$lng&rtt=auto'
          : 'yandexmaps://maps.yandex.ru/?text=$text',
    // 2GIS: longitude first
    NavApp.dgis =>
      point
          ? 'dgis://2gis.ru/routeSearch/rsType/car/to/$lng,$lat/go'
          : 'dgis://2gis.ru/search/$text',
    NavApp.googleMaps =>
      point
          ? 'google.navigation:q=$lat,$lng&mode=d'
          : 'google.navigation:q=$text&mode=d',
    NavApp.otherMap =>
      point
          ? (text.isEmpty
                ? 'geo:0,0?q=$lat,$lng'
                : 'geo:0,0?q=$lat,$lng($text)')
          : 'geo:0,0?q=$text',
    NavApp.browser =>
      'https://www.google.com/maps/dir/?api=1&destination='
          '${point ? '$lat%2C$lng' : text}',
  };
  return Uri.parse(link);
}

/// A `tel:` link for [phone], or `null` when it is not a plain number: an optional `+` and 3 to 15 digits. Spaces,
/// dashes, dots and brackets are dropped; an extension or a pause sequence (`;`, `,`) is cut off; service codes
/// (`*`, `#`) are never dialled.
Uri? telUri(String phone) {
  String value = phone.trim();
  if (value.toLowerCase().startsWith('tel:')) value = value.substring(4);
  final int cut = value.indexOf(RegExp('[;,]'));
  if (cut >= 0) value = value.substring(0, cut);
  value = value.replaceAll(RegExp(r'[\s\-.()]'), '');
  if (!RegExp(r'^\+?[0-9]{3,15}$').hasMatch(value)) return null;
  return Uri.parse('tel:$value');
}

/// Opens links in other apps.
abstract class LinkLauncher {
  /// Whether some installed app answers [link].
  Future<bool> canOpen(Uri link);

  /// Opens [link] outside the app. False when nothing opened.
  Future<bool> open(Uri link);
}

/// [LinkLauncher] with `url_launcher`.
class UrlLauncherLinks implements LinkLauncher {
  const UrlLauncherLinks();

  @override
  Future<bool> canOpen(Uri link) => url.canLaunchUrl(link);

  @override
  Future<bool> open(Uri link) =>
      url.launchUrl(link, mode: url.LaunchMode.externalApplication);
}

/// [LinkLauncher] for tests: [schemes] are the installed apps.
class FakeLinkLauncher implements LinkLauncher {
  FakeLinkLauncher({required this.schemes});

  final Set<String> schemes;
  final List<Uri> opened = <Uri>[];
  bool failOpen = false;
  bool throwAll = false;

  @override
  Future<bool> canOpen(Uri link) async {
    if (throwAll) throw StateError('launcher');
    return schemes.contains(link.scheme);
  }

  @override
  Future<bool> open(Uri link) async {
    if (throwAll) throw StateError('launcher');
    if (failOpen || !schemes.contains(link.scheme)) return false;
    opened.add(link);
    return true;
  }
}

/// Where the chosen navigator is kept between runs.
abstract class ChoiceStore {
  Future<String?> read();
  Future<void> write(String? value);
}

class MemoryChoiceStore implements ChoiceStore {
  String? value;
  bool fail = false;

  @override
  Future<String?> read() async {
    if (fail) throw StateError('store');
    return value;
  }

  @override
  Future<void> write(String? value) async {
    if (fail) throw StateError('store');
    this.value = value;
  }
}

/// [ChoiceStore] in plain preferences, under [key].
class PrefsChoiceStore implements ChoiceStore {
  const PrefsChoiceStore(this.key);

  final String key;

  @override
  Future<String?> read() async =>
      (await SharedPreferences.getInstance()).getString(key);

  @override
  Future<void> write(String? value) async {
    final SharedPreferences prefs = await SharedPreferences.getInstance();
    if (value == null) {
      await prefs.remove(key);
    } else {
      await prefs.setString(key, value);
    }
  }
}

/// Phone calls and routes in other apps. Only installed apps are offered; the navigator the person chose is
/// remembered until it is uninstalled or they choose another. Never throws.
class LinkOpener {
  LinkOpener({required this._launcher, required this._store});

  final LinkLauncher _launcher;
  final ChoiceStore _store;

  static const NavTarget _probe = NavTarget(lat: 41.3, lng: 69.2, address: '');

  Future<bool> _installed(NavApp app) async {
    try {
      return await _launcher.canOpen(navUri(app, _probe));
    } on Object {
      return false;
    }
  }

  /// The installed apps a route can be opened in, in the order of [NavApp].
  Future<List<NavApp>> navApps() async => <NavApp>[
    for (final NavApp app in NavApp.values)
      if (await _installed(app)) app,
  ];

  /// The remembered navigator, when it is still installed.
  Future<NavApp?> remembered() async {
    try {
      final String? name = await _store.read();
      for (final NavApp app in NavApp.values) {
        if (app.name == name) return await _installed(app) ? app : null;
      }
    } on Object {
      // no memory: the person is asked
    }
    return null;
  }

  /// Remembers [app], or forgets the choice with `null`.
  Future<void> remember(NavApp? app) async {
    try {
      await _store.write(app?.name);
    } on Object {
      // asked again next time
    }
  }

  /// Opens [target] in [app]; with [remember] the app becomes the remembered one when it opened.
  Future<bool> navigate(
    NavTarget target,
    NavApp app, {
    bool remember = false,
  }) async {
    if (!target.usable) return false;
    try {
      if (!await _launcher.open(navUri(app, target))) return false;
    } on Object {
      return false;
    }
    if (remember) await this.remember(app);
    return true;
  }

  /// Opens the dialer with [phone] typed in (the person presses the call button: no call permission is needed).
  Future<bool> call(String phone) async {
    final Uri? link = telUri(phone);
    if (link == null) return false;
    try {
      return await _launcher.open(link);
    } on Object {
      return false;
    }
  }
}
