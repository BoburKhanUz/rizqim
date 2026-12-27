import 'feature.dart';
import 'features/login/l10n.dart';
import 'features/login/routes.dart';
import 'features/settings/l10n.dart';
import 'features/settings/routes.dart';
import 'features/shift/l10n.dart';
import 'features/shift/routes.dart';
import 'features/orders/l10n.dart';
import 'features/orders/routes.dart';
import 'features/order_detail/l10n.dart';
import 'features/order_detail/routes.dart';
import 'features/confirm/l10n.dart';
import 'features/confirm/routes.dart';
import 'features/failed/l10n.dart';
import 'features/failed/routes.dart';
import 'features/alerts/l10n.dart';
import 'features/alerts/routes.dart';
import 'features/onboarding/l10n.dart';
import 'features/onboarding/routes.dart';
import 'features/cash/l10n.dart';
import 'features/cash/routes.dart';
import 'features/earnings/l10n.dart';
import 'features/earnings/routes.dart';
import 'features/field_test/l10n.dart';
import 'features/field_test/routes.dart';
import 'l10n/common.dart';
import 'l10n/l10n.dart';

/// The registry of the app's features: the one place that knows them all. Owned by wave K1-A2 (docs/PHASE7_PLAN.md,
/// K0-A row: "xususiyat ro'yxatga olish nuqtalari").
///
/// Why it exists: several agents build features at the same time, and each must be able to add texts and screens
/// without touching a file another agent edits. So every feature of stage 7A already has its folder with an empty
/// `l10n.dart` and `routes.dart`, and all of them are listed below. A feature's agent fills in its own two files
/// (and adds screens next to them); this file changes only when a feature is added or removed.
///
/// Rules, checked by test/registry_test.dart and test/l10n_test.dart:
/// * text keys start with the feature's name in camelCase and a dot (`orderDetail.title`), or with `reason.` for a
///   server refusal code; no key appears twice in the whole app;
/// * route names start with `/` and the feature's folder name (`/order_detail`); no name appears twice;
/// * every text has all three languages and the same `{placeholders}` in each.
const List<CourierFeature> courierFeatures = <CourierFeature>[
  // Not a folder under features/: texts shared by every screen and the server's refusal codes
  CourierFeature(name: 'common', l10n: commonL10n),
  CourierFeature(name: 'reason', l10n: reasonL10n),
  CourierFeature(name: 'login', l10n: loginL10n, routes: loginRoutes),
  CourierFeature(name: 'settings', l10n: settingsL10n, routes: settingsRoutes),
  CourierFeature(name: 'shift', l10n: shiftL10n, routes: shiftRoutes),
  CourierFeature(name: 'orders', l10n: ordersL10n, routes: ordersRoutes),
  CourierFeature(
    name: 'order_detail',
    l10n: orderDetailL10n,
    routes: orderDetailRoutes,
  ),
  CourierFeature(name: 'confirm', l10n: confirmL10n, routes: confirmRoutes),
  CourierFeature(name: 'failed', l10n: failedL10n, routes: failedRoutes),
  CourierFeature(name: 'alerts', l10n: alertsL10n, routes: alertsRoutes),
  CourierFeature(
    name: 'onboarding',
    l10n: onboardingL10n,
    routes: onboardingRoutes,
  ),
  CourierFeature(name: 'cash', l10n: cashL10n, routes: cashRoutes),
  CourierFeature(name: 'earnings', l10n: earningsL10n, routes: earningsRoutes),
  CourierFeature(
    name: 'field_test',
    l10n: fieldTestL10n,
    routes: fieldTestRoutes,
  ),
];

/// Every text of the app, by key. A key that two features define is kept from the first one; the test fails on it.
Map<String, L10nText> mergedTexts([
  List<CourierFeature> features = courierFeatures,
]) {
  final Map<String, L10nText> all = <String, L10nText>{};
  for (final CourierFeature feature in features) {
    for (final MapEntry<String, L10nText> entry in feature.l10n.entries) {
      all.putIfAbsent(entry.key, () => entry.value);
    }
  }
  return all;
}

/// The route named [name], or `null`.
CourierRoute? findRoute(
  String? name, [
  List<CourierFeature> features = courierFeatures,
]) {
  if (name == null) return null;
  for (final CourierFeature feature in features) {
    for (final CourierRoute route in feature.routes) {
      if (route.name == name) return route;
    }
  }
  return null;
}
