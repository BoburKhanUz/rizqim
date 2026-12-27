import 'package:flutter/widgets.dart';

import 'l10n/l10n.dart';
import 'services.dart';

/// Builds the screen of a named route. [arguments] is what `Navigator.pushNamed` was given.
typedef PartnerPageBuilder = Widget Function(
  BuildContext context,
  PartnerServices services,
  Object? arguments,
);

/// One named route of a feature (`features/<x>/routes.dart`). Names start with `/` and the feature's name
/// (`/orders`, `/orders/detail`), so two features can never collide.
@immutable
class PartnerRoute {
  const PartnerRoute(this.name, this.builder);

  final String name;
  final PartnerPageBuilder builder;
}

/// A feature as the app sees it: its texts and its routes. The registry (lib/src/registry.dart) lists them all.
@immutable
class PartnerFeature {
  const PartnerFeature({
    required this.name,
    this.l10n = const <String, L10nText>{},
    this.routes = const <PartnerRoute>[],
  });

  /// The folder under `lib/src/features/` and the prefix of the feature's text keys and route names.
  final String name;
  final L10nTable l10n;
  final List<PartnerRoute> routes;
}
