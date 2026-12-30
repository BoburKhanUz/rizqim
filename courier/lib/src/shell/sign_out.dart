import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';

import '../l10n/l10n.dart';
import '../services.dart';
import 'session_controller.dart';

/// Signing out by hand, with its questions: refused while a delivery is in hand (the orders are named) and while a
/// blocked courier's actions wait, asked once, and asked again when actions still wait for a connection.
Future<void> signOutByHand(BuildContext context) async {
  final CourierServices services = CourierScope.of(context);
  final SessionController session = services.session;
  final CourierStore store = services.store;
  if (store.signOutCheck.refused) return _refused(context, store);
  final bool sure = await _ask(
    context,
    title: 'settings.signOut.ask',
    text: store.onShift && !store.shiftOnOtherDevice
        ? (store.isFleet
              ? 'settings.signOut.onShift.fleet'
              : 'settings.signOut.onShift')
        : 'settings.signOut.text',
  );
  if (!sure || !context.mounted) return;
  SignOutAnswer answer = await session.signOut();
  if (answer == SignOutAnswer.needsConfirmation && context.mounted) {
    final bool still = await _ask(
      context,
      title: 'settings.signOut.waiting',
      text: 'settings.signOut.waiting.text',
      args: <String, Object?>{'count': store.pendingActions.length},
    );
    if (!still) return;
    answer = await session.signOut(confirmed: true);
  }
  // A delivery was picked up while the question was on the screen
  if (answer == SignOutAnswer.refused && context.mounted) {
    return _refused(context, store);
  }
}

Future<void> _refused(BuildContext context, CourierStore store) {
  final AppL10n tr = context.tr;
  final SignOutCheck check = store.signOutCheck;
  return showDialog<void>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      key: const Key('sign-out-refused'),
      scrollable: true,
      title: Text(tr.t('settings.signOut.refused')),
      content: Text(
        check.onTheWay.isEmpty
            ? tr.t('settings.signOut.refused.blocked', <String, Object?>{
                'count': check.waitingActions,
              })
            : tr.t('settings.signOut.refused.text', <String, Object?>{
                'orders': check.onTheWay
                    .map((Delivery d) => d.orderCode)
                    .join(', '),
              }),
      ),
      actions: <Widget>[
        FilledButton(
          key: const Key('sign-out-refused-ok'),
          onPressed: () => Navigator.of(context).pop(),
          child: Text(tr.t('common.understood')),
        ),
      ],
    ),
  );
}

Future<bool> _ask(
  BuildContext context, {
  required String title,
  required String text,
  Map<String, Object?> args = const <String, Object?>{},
}) async {
  final AppL10n tr = context.tr;
  final bool? sure = await showDialog<bool>(
    context: context,
    builder: (BuildContext context) => AlertDialog(
      scrollable: true,
      title: Text(tr.t(title)),
      content: Text(tr.t(text, args)),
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
