import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'feature.dart';
import 'l10n/l10n.dart';
import 'registry.dart';
import 'services.dart';
import 'shell/home_page.dart';
import 'theme.dart';

/// The courier app. Wave K0-A: the scaffold (theme, three languages, the feature registry's routes) and a home page
/// that leads to the field test. The sign-in gate, the shell and the update gate are wave K1-A2
/// (`lib/src/shell`).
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
        final CourierL10n l10n = CourierL10n(services.language.language, texts);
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
            if (route == null) return null;
            return MaterialPageRoute<Object?>(
              settings: settings,
              builder: (BuildContext context) =>
                  route.builder(context, services, settings.arguments),
            );
          },
          home: const HomePage(),
        );
      },
    );
  }
}
