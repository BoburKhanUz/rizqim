import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';

import '../features/onboarding/location_page.dart';
import '../features/onboarding/routes.dart';
import '../l10n/l10n.dart';
import '../platform/courier_platform.dart';
import '../platform/offer_readiness.dart';
import '../services.dart';
import 'error_text.dart';

/// Moves the shift that is open on another phone to this one, after a question. `true`: it is here now.
Future<bool> takeOverShift(BuildContext context) async {
  final AppL10n tr = context.tr;
  final CourierStore store = CourierScope.of(context).store;
  final CourierPlatform platform = PlatformScope.of(context);
  final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
  final bool? sure = await showDialog<bool>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      scrollable: true,
      title: Text(tr.t('common.takeover.ask')),
      content: Text(tr.t('common.takeover.askText')),
      actions: <Widget>[
        TextButton(
          onPressed: () => Navigator.of(context).pop(false),
          style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
          child: Text(tr.t('common.cancel')),
        ),
        FilledButton(
          key: const Key('takeover-yes'),
          onPressed: () => Navigator.of(context).pop(true),
          child: Text(tr.t('common.takeover.action')),
        ),
      ],
    ),
  );
  if (sure != true) return false;
  final OfferReadiness readiness = await platform.offers.check();
  if (!context.mounted) return false;
  final bool? location = await locationForShift(context);
  try {
    await store.startShift(
      takeover: true,
      notificationsEnabled: readiness.notificationsEnabled,
      locationEnabled: location,
    );
    return true;
  } on CourierApiException catch (e) {
    messenger.showSnackBar(SnackBar(content: Text(errorText(tr, e))));
    // The page that repairs it is one the app has
    if ((e.reason == RefusalReason.notificationsRequired ||
            e.reason == RefusalReason.trackingRequired) &&
        context.mounted) {
      unawaited(Navigator.of(context).pushNamed<Object?>(onboardingRoute));
    }
    return false;
  } on StateError {
    // the session ended while the question was on the screen
    return false;
  }
}
