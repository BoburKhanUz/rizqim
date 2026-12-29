import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';
import '../billing/payment_messages.dart';

/// What a payout is asked with: its request's fields, and what the till needs when the answer comes.
typedef PayoutBody = Map<String, Object?>;

/// The money that leaves the drawer for one banquet or booking ([uuid]): advances given back, a cancellation's refund,
/// a deposit. While its answer has not come (no connection, a gateway's 502/503/504, 409 "still running", the page
/// closed before it) nobody knows whether the money was written, so the request stays with its key, body and approval in
/// the app's [LostRequestMemory], as an unanswered payment does, and is the first thing [send] asks again, whatever is
/// chosen next. The server answers a repeat from its record; the receipt and the drawer come with that answer, once.
class CashPayout {
  CashPayout(PosScope scope, String uuid)
    : _memory = scope.services.lostRequests,
      _slot = 'cash.payout:$uuid';

  final LostRequestMemory _memory;
  final String _slot;

  /// The body of the request nobody knows the end of; `null`: none.
  PayoutBody? get unanswered {
    final LostRequestEntry? kept = _memory.entry(_slot);
    return kept == null ? null : jsonDecode(kept.signature) as PayoutBody;
  }

  /// Sends the [unanswered] request again or, without one, [body]. A drawer that should hold less than the sum is a
  /// question, once (as at a refund), never a block: told `not_enough_cash` (nothing is written) and answered
  /// [confirmLabel], it goes again with `cash_short_ok`, and the manager's approval still stands. [held]: the server has
  /// told already (the settlement), so it asks at once. `null`: the cashier chose not to go on, nothing is written.
  Future<T?> send<T extends Object>(
    BuildContext context, {
    required FutureOr<PayoutBody> Function() body,
    required String confirmLabel,
    required Future<T> Function(PayoutBody body, String? token, String key)
    request,
    PosMoney? held,
  }) async {
    final LostRequestEntry? kept = _memory.entry(_slot);
    final PayoutBody? asked = unanswered;
    String? token = kept?.token;

    Future<T?> go(bool shortOk) async {
      final PayoutBody full = <String, Object?>{
        ...(asked ?? await body()),
        'cash_short_ok': shortOk,
      };
      if (!context.mounted) return null;
      final String signature = jsonEncode(full);
      final bool again = kept?.signature == signature;
      try {
        final T done = await withApproval<T>(context, (String? granted) {
          token = granted ?? token;
          final String key = again ? kept!.key : newIdempotencyKey();
          // Before it goes out: whatever happens to the page or the answer, this is what is asked again
          _memory.put(
            _slot,
            LostRequestEntry(signature: signature, key: key, token: token),
          );
          return request(full, token, key);
        });
        // A page closed meanwhile shows nothing: the next one asks for the receipt and the drawer
        if (context.mounted) _memory.remove(_slot);
        return done;
      } on Object catch (e) {
        if (!_unanswered(e, again: again)) _memory.remove(_slot);
        rethrow;
      }
    }

    if (asked?['cash_short_ok'] == true) return go(true);
    PosMoney? told = asked == null ? held : null;
    if (told == null) {
      try {
        return await go(false);
      } on PosConflict catch (e) {
        told = e.reason == 'not_enough_cash'
            ? PosMoney.tryParse(e.data['expected_cash'])
            : null;
        if (told == null) rethrow;
      }
    }
    if (!context.mounted) return null;
    final bool yes = await confirmAction(
      context,
      title: 'Kassada pul kam',
      message: shortDrawerText(told),
      confirmLabel: confirmLabel,
      confirmVariant: RzButtonVariant.danger,
    );
    return yes ? go(true) : null;
  }

  /// [again]: it was asked before, so a refusal given before the server looks at the key says nothing about it.
  static bool _unanswered(Object e, {required bool again}) => switch (e) {
    PosOfflineUnavailable() => again,
    PosNetworkException() => true,
    PosException(statusCode: 502 || 503 || 504) => true,
    PosException(statusCode: 409, reason: null) => true,
    PosException(statusCode: 401 || 429) => again,
    _ => false,
  };
}

/// Said on every page of the banquet or booking while [CashPayout.unanswered]; [onAsk] asks for the answer.
class UnansweredPayoutNotice extends StatelessWidget {
  const UnansweredPayoutNotice({super.key, required this.onAsk});

  final VoidCallback? onAsk;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: NoticeBanner(
      message: "Oxirgi so'rovning javobi kelmadi: pul qaytarilgani noma'lum. Mijozga pul berishdan oldin javobini so'rang.",
      action: TextButton(
        key: const ValueKey<String>('payout-ask'),
        onPressed: onAsk,
        child: const Text("Javobini so'rash"),
      ),
    ),
  );
}
