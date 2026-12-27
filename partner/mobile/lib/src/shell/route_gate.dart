import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';

import '../features/alert_settings/routes.dart';
import 'session_builder.dart';
import 'sign_out.dart';
import 'update_page.dart';

/// The features an outdated app keeps (docs/PHASE8_PLAN.md 1: "signal va qabul ishlayveradi"): the alarm, its settings
/// (it still rings, so it can still be switched off for the night) and what makes it heard, the orders and everything done to one. Every other screen closes with "update", a new feature too until it
/// is named here.
const Set<String> keptWhenOutdated = <String>{
  'alert',
  'alert_settings',
  'onboarding',
  'orders',
  'order_detail',
  'cancel',
  'courier',
  'field_test',
};

/// The screens that need nobody signed in.
const Set<String> openToAll = <String>{'field_test'};

/// The feature a route belongs to: `/order_detail/x` is `order_detail`.
String featureOf(String route) => route.split('/')[1];

/// Stands in front of every pushed screen (`PartnerApp`): it closes with the session it belongs to, and gives way to
/// "update" in an app the server calls too old, except [keptWhenOutdated].
class RouteGate extends StatelessWidget {
  const RouteGate({super.key, required this.route, required this.child});

  final String route;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final String feature = featureOf(route);
    if (openToAll.contains(feature)) return child;
    return SessionBuilder(
      builder: (BuildContext context, SessionRepository session) {
        if (session.stage == SessionStage.signedOut) return const _Closing();
        if (session.update == UpdateNeed.required &&
            !keptWhenOutdated.contains(feature)) {
          return UpdatePage(
            url: session.bootstrap?.app.updateUrl,
            text: 'common.update.closed',
            back: () => Navigator.of(context).pop(),
            alarm: () =>
                Navigator.of(context).pushNamed<Object?>(alertSettingsRoute),
            signOut: () => unawaited(signOutByHand(context)),
          );
        }
        return child;
      },
    );
  }
}

/// Leaves as soon as it is on top: a screen above it (the field test) may outlive the session.
class _Closing extends StatelessWidget {
  const _Closing();

  @override
  Widget build(BuildContext context) {
    final ModalRoute<Object?>? route = ModalRoute.of(context);
    if (route != null && route.isCurrent && !route.isFirst) {
      WidgetsBinding.instance.addPostFrameCallback((Duration _) {
        if (context.mounted && route.isCurrent) Navigator.of(context).pop();
      });
      WidgetsBinding.instance.ensureVisualUpdate();
    }
    return const Scaffold(body: SizedBox.expand());
  }
}
