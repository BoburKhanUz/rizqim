import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'feature.dart';
import 'l10n/l10n.dart';
import 'platform/private_screen.dart';
import 'registry.dart';
import 'services.dart';
import 'shell/shell_gate.dart';
import 'shell/tabs.dart';
import 'theme.dart';

/// The courier app: the theme, three languages, the feature registry's routes, and [ShellGate] as the first route
/// (sign-in, shell, update gate).
class CourierApp extends StatelessWidget {
  const CourierApp({
    super.key,
    required this.services,
    this.themeMode = ThemeMode.system,
    this.features = courierFeatures,
  });

  final CourierServices services;

  /// For tests and screenshots (default: the system's).
  final ThemeMode themeMode;

  /// The registered features (tests may pass their own).
  final List<CourierFeature> features;

  @override
  Widget build(BuildContext context) {
    final Map<String, L10nText> texts = mergedTexts(features);
    return ListenableBuilder(
      listenable: services.language,
      builder: (BuildContext context, Widget? _) {
        final AppL10n l10n = AppL10n(services.language.language, texts);
        return MaterialApp(
          onGenerateTitle: (BuildContext _) => l10n.t('common.appName'),
          debugShowCheckedModeBanner: false,
          theme: courierLightTheme(),
          darkTheme: courierDarkTheme(),
          themeMode: themeMode,
          locale: services.language.language.locale,
          supportedLocales: <Locale>[
            for (final AppLanguage language in AppLanguage.values)
              language.locale,
          ],
          // Material's own texts (copy/paste menu, tooltips, pickers); the app's texts come from [L10nScope]
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          // Above the navigator: dialogs and pushed routes see the services and the texts too
          builder: (BuildContext context, Widget? child) => CourierScope(
            services: services,
            child: L10nScope(
              l10n: l10n,
              child: child ?? const SizedBox.shrink(),
            ),
          ),
          onGenerateRoute: (RouteSettings settings) {
            final CourierRoute? route = findRoute(settings.name, features);
            // The shell's sections have no frame of their own: they are shown by `openTab`, not pushed. The earnings are a
            // section for a RIZQIM courier only
            if (route == null ||
                shownTabs(services.session.store)
                    .any((ShellTab t) => t.route == route.name)) {
              return null;
            }
            return MaterialPageRoute<Object?>(
              settings: settings,
              builder: (BuildContext context) {
                final Widget page = route.builder(
                  context,
                  services,
                  settings.arguments,
                );
                return route.private ? PrivateScreen(child: page) : page;
              },
            );
          },
          home: const ShellGate(),
        );
      },
    );
  }
}
