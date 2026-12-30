import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../shell/approval_dialog.dart';
import '../../shell/pos_scope.dart';
import '../billing/cashier_ui.dart';
import '../billing/payment_messages.dart';

/// What a payout is asked with: its request's fields, and what the till needs when the answer comes. `words` names it to
/// the cashier, with its sum.
typedef PayoutBody = Map<String, Object?>;

/// The money that leaves the drawer for one banquet or booking ([uuid]): advances given back, a cancellation's refund,
/// a deposit; and what is given back of one payment of a bill ([uuid] is the payment's). While its answer has not come (no connection, a gateway's 502/503/504, 409 "still running", the page
/// closed before it) nobody knows whether the money was written, so the request stays with its key, body and approval in
/// the app's [LostRequestMemory], as an unanswered payment does. It comes before any other payout, but it may never have
/// reached the server: [clear] finds out first, so that it is not carried out in place of what was pressed. The server
/// answers a repeat from its record; the receipt and the drawer come with that answer, once.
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

  /// [body] is the [unanswered] request itself: the same action, sum, reason and payment.
  bool isKept(PayoutBody body) {
    final PayoutBody? kept = unanswered;
    return kept != null && sameChoice(kept, body);
  }

  /// The cashier chose the same in both.
  static bool sameChoice(PayoutBody a, PayoutBody b) {
    PayoutBody chosen(PayoutBody b) =>
        <String, Object?>{...b}
          ..removeWhere((String k, _) => _notChosen.contains(k));
    return mapEquals(chosen(a), chosen(b));
  }

  /// What the till adds by itself, not the cashier's choice.
  static const Set<String> _notChosen = <String>{
    'cash_short_ok',
    'shift_uuid',
    'before',
    'was',
  };

  /// Before [send]: may it go on? With an [unanswered] request, only the very same one [pressed] again goes without a
  /// question. For anything else (`null`: "Javobini so'rash") the server is read first: [notDone] says `null` when it
  /// shows the request done (then [send] asks for its answer), else what it would do now, and the cashier chooses to
  /// send it or to drop it ("Kerak emas") and go on with what they pressed. A read that fails is thrown: nothing is
  /// sent, the request stays; so it does when the question is closed (`false`).
  Future<bool> clear(
    BuildContext context,
    PayoutBody? pressed, {
    required Future<String?> Function(PayoutBody kept) notDone,
  }) async {
    final PayoutBody? kept = unanswered;
    if (kept == null || (pressed != null && isKept(pressed))) return true;
    final String? words = await notDone(kept);
    if (words == null) return true;
    if (!context.mounted) return false;
    final bool? send = await showDialog<bool>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        key: const ValueKey<String>('payout-not-done'),
        title: const Text("Avvalgi so'rov bajarilmagan"),
        content: Text(
          "$words. Javobi kelmagan edi, serverda hali bajarilmagan. Hozir bajarilsinmi?",
        ),
        actions: <Widget>[
          RzButton(
            label: 'Kerak emas',
            variant: RzButtonVariant.ghost,
            onPressed: () => Navigator.pop(context, false),
          ),
          RzButton(
            label: 'Hozir bajarish',
            variant: RzButtonVariant.danger,
            onPressed: () => Navigator.pop(context, true),
          ),
        ],
      ),
    );
    if (send == false) _memory.remove(_slot);
    return send != null;
  }

  /// Sends the [unanswered] request again ([clear] comes first) or, without one, [body]. A drawer that should hold less than the sum is a
  /// question, once (as at a refund), never a block: told `not_enough_cash` (nothing is written) and answered
  /// [confirmLabel], it goes again with `cash_short_ok`, and the manager's approval still stands. [held]: the server has
  /// told already (the settlement), so it asks at once. `null`: the cashier chose not to go on, nothing is written.
  /// Without [confirmLabel] the caller asks by itself: `not_enough_cash` is thrown to it, and it sends again with
  /// [shortOk] and the approval ([approvalToken]) that still stands.
  Future<T?> send<T extends Object>(
    BuildContext context, {
    required FutureOr<PayoutBody> Function() body,
    String? confirmLabel,
    required Future<T> Function(PayoutBody body, String? token, String key)
    request,
    PosMoney? held,
    bool shortOk = false,
    String? approvalToken,
  }) async {
    final LostRequestEntry? kept = _memory.entry(_slot);
    final PayoutBody? asked = unanswered;
    String? token = kept == null ? approvalToken : kept.token;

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
    if (confirmLabel == null) return go(asked == null && shortOk);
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

/// Said on every page of the banquet or booking while [CashPayout.unanswered] ([kept]); [onAsk] finds out what became of
/// it ([CashPayout.clear]).
class UnansweredPayoutNotice extends StatelessWidget {
  const UnansweredPayoutNotice({
    super.key,
    required this.kept,
    required this.onAsk,
  });

  final PayoutBody kept;
  final VoidCallback? onAsk;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: NoticeBanner(
      message:
          "Oxirgi so'rovning javobi kelmadi: ${kept['words']}. Bajarilgani noma'lum. Mijozga pul berishdan oldin javobini so'rang.",
      action: TextButton(
        key: const ValueKey<String>('payout-ask'),
        onPressed: onAsk,
        child: const Text("Javobini so'rash"),
      ),
    ),
  );
}
