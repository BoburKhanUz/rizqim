import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'feature.dart';
import 'features/alert/alarm_controller.dart';
import 'features/alert/alarm_host.dart';
import 'l10n/l10n.dart';
import 'registry.dart';
import 'services.dart';
import 'shell/home_page.dart';
import 'shell/route_gate.dart';
import 'shell/shell_gate.dart';
import 'theme.dart';

/// The partner app: the theme, three languages, the feature registry's routes, and what is under them all: the gate of
/// the session ([ShellGate]), or in a build without a server the home page that leads to the field test.
class PartnerApp extends StatefulWidget {
  const PartnerApp({
    super.key,
    required this.services,
    this.themeMode = ThemeMode.system,
    this.features = partnerFeatures,
  });

  final PartnerServices services;

  /// For tests and screenshots (default: the system's).
  final ThemeMode themeMode;

  /// The registered features (tests may pass their own).
  final List<PartnerFeature> features;

  @override
  State<PartnerApp> createState() => _PartnerAppState();
}

class _PartnerAppState extends State<PartnerApp> {
  final GlobalKey<NavigatorState> _navigator = GlobalKey<NavigatorState>();
  AppLifecycleListener? _lifecycle;

  /// The alarm over the whole app; `null` in a build without a server.
  AlarmController? _alarm;

  PartnerServices get services => widget.services;

  @override
  void initState() {
    super.initState();
    // Every start: the phone is told which server its memory of alerts belongs to (another server's alert ids
    // mean nothing here)
    unawaited(services.alerts.setServer(services.serverName));
    // With a session the push token follows it (SessionLink), and the alarm is there before the first frame
    if (services.hasData) {
      _alarm = AlarmController(
        services,
        navigator: _navigator,
        texts: mergedTexts(widget.features),
      )..start();
      return;
    }
    unawaited(services.tokens.start());
    // Back on screen: a token that Firebase replaced in the meantime is uploaded
    _lifecycle = AppLifecycleListener(
      onResume: () => unawaited(services.tokens.resumed()),
    );
  }

  @override
  void dispose() {
    _lifecycle?.dispose();
    _alarm?.dispose();
    widget.services.photos.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final List<PartnerFeature> features = widget.features;
    final Map<String, L10nText> texts = mergedTexts(features);
    return ListenableBuilder(
      listenable: services.language,
      builder: (BuildContext context, Widget? _) {
        final AppL10n l10n = AppL10n(services.language.language, texts);
        return MaterialApp(
          navigatorKey: _navigator,
          onGenerateTitle: (BuildContext _) => l10n.t('common.appName'),
          debugShowCheckedModeBanner: false,
          theme: partnerLightTheme(),
          darkTheme: partnerDarkTheme(),
          themeMode: widget.themeMode,
          locale: services.language.language.locale,
          supportedLocales: <Locale>[
            for (final AppLanguage language in AppLanguage.values)
              language.locale,
          ],
          // Material's own texts (copy/paste menu, tooltips, pickers); the app's texts come from [L10nScope]
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          // Above the navigator: dialogs and pushed routes see the services and the texts too
          builder: (BuildContext context, Widget? child) {
            final Widget pages = child ?? const SizedBox.shrink();
            final AlarmController? alarm = _alarm;
            return PartnerScope(
              services: services,
              child: L10nScope(
                l10n: l10n,
                child: alarm == null
                    ? pages
                    : AlarmHost(controller: alarm, child: pages),
              ),
            );
          },
          onGenerateRoute: (RouteSettings settings) {
            final PartnerRoute? route = findRoute(settings.name, features);
            if (route == null) return null;
            return MaterialPageRoute<Object?>(
              settings: settings,
              builder: (BuildContext context) {
                final Widget page = route.builder(
                  context,
                  services,
                  settings.arguments,
                );
                return services.hasData
                    ? RouteGate(route: route.name, child: page)
                    : page;
              },
            );
          },
          home: services.hasData ? const ShellGate() : const HomePage(),
        );
      },
    );
  }
}
