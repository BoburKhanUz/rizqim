import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';

import '../l10n/l10n.dart';
import '../services.dart';

/// Signing out by hand, asked once: this phone will not ring any more. Without a connection it goes the same way, the
/// server is told later (`SignOuts`), and the question says so.
Future<void> signOutByHand(BuildContext context) async {
  final PartnerServices services = PartnerScope.of(context);
  if (!await askSignOut(context, services.data.session)) return;
  await signOutHere(services);
}

/// The phone is told first, and keeps it through a restart: whatever becomes of the request to the server, no push
/// rings here for the person who left. If the sign-out itself fails, nobody has left: the phone rings on.
Future<void> signOutHere(PartnerServices services) async {
  await services.alerts.signedIn(false);
  final SessionRepository session = services.data.session;
  try {
    await session.signOut();
  } on Object {
    if (session.stage != SessionStage.signedOut) {
      await services.alerts.signedIn(true);
    }
    rethrow;
  }
}

Future<bool> askSignOut(BuildContext context, SessionRepository session) async {
  final AppL10n tr = context.tr;
  final bool offline = session.problem?.failure == ApiFailure.network;
  final bool? sure = await showDialog<bool>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      scrollable: true,
      title: Text(tr.t('common.signOut.ask')),
      content: Text(
        <String>[
          tr.t('common.signOut.text'),
          if (offline) tr.t('common.signOut.offline'),
        ].join('\n\n'),
      ),
      actions: <Widget>[
        TextButton(
          key: const Key('sign-out-cancel'),
          onPressed: () => Navigator.of(context).pop(false),
          style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
          child: Text(tr.t('common.cancel')),
        ),
        FilledButton(
          key: const Key('sign-out-yes'),
          onPressed: () => Navigator.of(context).pop(true),
          child: Text(tr.t('common.signOut')),
        ),
      ],
    ),
  );
  return sure ?? false;
}
