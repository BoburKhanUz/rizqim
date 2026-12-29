import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../billing/cashier_ui.dart';
import '../billing/payment_messages.dart';

/// Money that leaves the drawer (a banquet's advance given back, a cancelled event's refund, a booking's deposit): a
/// drawer that should hold less than the sum is a question, once (as at a refund), never a block. [send] goes first
/// with `shortOk` false; told `not_enough_cash` (nothing is written) and answered [confirmLabel], it goes again with
/// true, and the manager's approval of the asked try still stands. [held]: the server has told already (the
/// settlement), so it asks at once. `null`: the cashier chose not to go on, nothing is written. A confirmed request
/// whose answer was lost goes again as it was (its key, its body), without the question: the server may have done it.
Future<T?> withShortDrawerWarning<T extends Object>(
  BuildContext context,
  LostRequest lost,
  String signature, {
  required String confirmLabel,
  required Future<T> Function(bool shortOk, String? token, String? key) send,
  PosMoney? held,
}) async {
  final String confirmed = '$signature|true';
  String? used;
  if (!lost.pendingFor(confirmed)) {
    PosMoney? told = held;
    if (told == null) {
      try {
        return await lost.run<T>(context, '$signature|false', (
          String? token,
          String? key,
        ) {
          used = token;
          return send(false, token, key);
        });
      } on PosConflict catch (e) {
        told = e.reason == 'not_enough_cash'
            ? PosMoney.tryParse(e.data['expected_cash'])
            : null;
        if (told == null) rethrow;
      }
    }
    if (!context.mounted) return null;
    final bool go = await confirmAction(
      context,
      title: 'Kassada pul kam',
      message: shortDrawerText(told),
      confirmLabel: confirmLabel,
      confirmVariant: RzButtonVariant.danger,
    );
    if (!go || !context.mounted) return null;
  }
  return lost.run<T>(
    context,
    confirmed,
    (String? token, String? key) => send(true, token, key),
    approvalToken: used,
  );
}
