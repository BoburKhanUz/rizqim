import 'feature.dart';
import 'features/alert/l10n.dart';
import 'features/alert/routes.dart';
import 'features/alert_settings/l10n.dart';
import 'features/alert_settings/routes.dart';
import 'features/cancel/l10n.dart';
import 'features/cancel/routes.dart';
import 'features/courier/l10n.dart';
import 'features/courier/routes.dart';
import 'features/field_test/l10n.dart';
import 'features/field_test/routes.dart';
import 'features/hours/l10n.dart';
import 'features/hours/routes.dart';
import 'features/login/l10n.dart';
import 'features/login/routes.dart';
import 'features/onboarding/l10n.dart';
import 'features/onboarding/routes.dart';
import 'features/order_detail/l10n.dart';
import 'features/order_detail/routes.dart';
import 'features/orders/l10n.dart';
import 'features/orders/routes.dart';
import 'features/settings/l10n.dart';
import 'features/settings/routes.dart';
import 'features/stock/l10n.dart';
import 'features/stock/routes.dart';
import 'features/stoplist/l10n.dart';
import 'features/stoplist/routes.dart';
import 'features/today/l10n.dart';
import 'features/today/routes.dart';
import 'l10n/common.dart';
import 'l10n/l10n.dart';

/// The registry of the app's features: the one place that knows them all (docs/PHASE8_PLAN.md, H0-A row:
/// "xususiyat ro'yxatga olish nuqtalari").
///
/// Why it exists: several agents build features at the same time, and each must be able to add texts and screens
/// without touching a file another agent edits. So every feature of waves H1 and H2 already has its folder with an
/// empty `l10n.dart` and `routes.dart`, and all of them are listed below. A feature's agent fills in its own two
/// files (and adds screens next to them); this file changes only when a feature is added or removed.
///
/// Rules, checked by test/registry_test.dart and test/l10n_test.dart:
/// * text keys start with the feature's name in camelCase and a dot (`orderDetail.title`), or with `reason.` for a
///   server refusal code; no key appears twice in the whole app;
/// * route names start with `/` and the feature's folder name (`/order_detail`); no name appears twice;
/// * every text has all three languages and the same `{placeholders}` in each.
const List<PartnerFeature> partnerFeatures = <PartnerFeature>[
  // Not a folder under features/: texts shared by every screen and the server's refusal codes
  PartnerFeature(name: 'common', l10n: commonL10n),
  PartnerFeature(name: 'reason', l10n: reasonL10n),
  PartnerFeature(name: 'login', l10n: loginL10n, routes: loginRoutes),
  PartnerFeature(name: 'settings', l10n: settingsL10n, routes: settingsRoutes),
  PartnerFeature(name: 'orders', l10n: ordersL10n, routes: ordersRoutes),
  PartnerFeature(
    name: 'order_detail',
    l10n: orderDetailL10n,
    routes: orderDetailRoutes,
  ),
  PartnerFeature(name: 'cancel', l10n: cancelL10n, routes: cancelRoutes),
  PartnerFeature(name: 'courier', l10n: courierL10n, routes: courierRoutes),
  PartnerFeature(name: 'alert', l10n: alertL10n, routes: alertRoutes),
  PartnerFeature(
    name: 'onboarding',
    l10n: onboardingL10n,
    routes: onboardingRoutes,
  ),
  PartnerFeature(name: 'stoplist', l10n: stoplistL10n, routes: stoplistRoutes),
  PartnerFeature(name: 'stock', l10n: stockL10n, routes: stockRoutes),
  PartnerFeature(name: 'hours', l10n: hoursL10n, routes: hoursRoutes),
  PartnerFeature(name: 'today', l10n: todayL10n, routes: todayRoutes),
  PartnerFeature(
    name: 'alert_settings',
    l10n: alertSettingsL10n,
    routes: alertSettingsRoutes,
  ),
  PartnerFeature(
    name: 'field_test',
    l10n: fieldTestL10n,
    routes: fieldTestRoutes,
  ),
];

/// Every text of the app, by key. A key that two features define is kept from the first one; the test fails on it.
Map<String, L10nText> mergedTexts([
  List<PartnerFeature> features = partnerFeatures,
]) {
  final Map<String, L10nText> all = <String, L10nText>{};
  for (final PartnerFeature feature in features) {
    for (final MapEntry<String, L10nText> entry in feature.l10n.entries) {
      all.putIfAbsent(entry.key, () => entry.value);
    }
  }
  return all;
}

/// The route named [name], or `null`.
PartnerRoute? findRoute(
  String? name, [
  List<PartnerFeature> features = partnerFeatures,
]) {
  if (name == null) return null;
  for (final PartnerFeature feature in features) {
    for (final PartnerRoute route in feature.routes) {
      if (route.name == name) return route;
    }
  }
  return null;
}
