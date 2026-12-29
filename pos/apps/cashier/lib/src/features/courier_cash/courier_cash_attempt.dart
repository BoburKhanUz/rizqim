import 'package:pos_data/pos_data.dart';

import 'unanswered_courier_cash.dart';

export 'unanswered_courier_cash.dart';

/// How the request goes out ([PosCourierCashRepository.receive] or [PosCourierCashRepository.payout]).
typedef CourierCashSend = Future<PosCourierHandover> Function(
  CourierCashRequest request,
  String idempotencyKey,
  String? approvalToken,
);

/// The manager's approval for [permission]; `null`: the window was closed.
typedef CourierCashApprove = Future<ApprovalToken?> Function(
  String permission,
  PosException cause,
);

/// What was written: [request] may be an earlier one than asked for ([CourierCashAttempt.run]).
typedef CourierCashDone = ({
  CourierCashRequest request,
  PosCourierHandover handover,
});

/// K2-P: one courier's receive or payout, sent so that the money is never taken twice.
///
/// * One `Idempotency-Key` per confirmation. The manager's approval is added under the same key: the server keeps only
///   what succeeded, a refusal leaves the key free.
/// * No answer, a request still running on the server (409 without a reason), a server error or an unreadable answer:
///   nobody knows whether the money was written. The request stays [pending] and the only thing that can be sent is that
///   very request (key, body, approval); the server answers it from its record if it was done. [UnansweredCourierCash]
///   keeps it: leaving the page, closing the app or another cashier does not lose it.
/// * Once a send went unanswered only an answer from behind the server's record of keys settles it ([_settled]).
/// * `busy` on a first send: nothing was written. The same confirmation goes again with the same key; another amount is
///   a new one.
/// * Any other refusal of a first send: nothing was written, the next confirmation is a new one.
class CourierCashAttempt {
  CourierCashAttempt({
    required this.slot,
    required this._kept,
    required this._send,
    required this._newKey,
    this.staffId,
  });

  final CourierCashSlot slot;

  /// Who sends: nobody may take or give their own money.
  final int? staffId;
  final UnansweredCourierCash _kept;
  final CourierCashSend _send;
  final String Function() _newKey;

  /// Manager PINs asked for one confirmation (an expired or used approval is asked again).
  static const int maxPrompts = 3;

  CourierCashSending? _busy;
  Future<CourierCashDone>? _running;

  /// The request nobody knows the end of; `null`: none.
  CourierCashRequest? get pending => _kept[slot]?.request;

  /// Sends [request], or the [pending] one instead of it. A second call while one is on its way is that one.
  Future<CourierCashDone> run(
    CourierCashRequest request, {
    required CourierCashApprove approve,
  }) => _running ??= _run(request, approve).whenComplete(() => _running = null);

  /// Sends the [pending] request again and nothing else; `null`: there is none any more (it was answered meanwhile).
  Future<CourierCashDone?> resend({required CourierCashApprove approve}) async {
    final CourierCashRequest? unanswered = pending;
    return unanswered == null ? null : run(unanswered, approve: approve);
  }

  Future<CourierCashDone> _run(
    CourierCashRequest wanted,
    CourierCashApprove approve,
  ) async {
    final CourierCashSending? unanswered = _kept[slot];
    final CourierCashRequest request = unanswered?.request ?? wanted;
    final CourierCashSending? before =
        unanswered ?? (_same(_busy?.request, request) ? _busy : null);
    _busy = null;
    final String key = before?.key ?? _newKey();
    String? token = before?.token;
    for (var prompts = 0; ; prompts++) {
      final CourierCashSending sending = CourierCashSending(
        request: request,
        key: key,
        token: token,
      );
      // Before it goes out: whatever happens to the page, the app or the answer, this is what is sent again
      await _kept.put(slot, sending);
      try {
        final PosCourierHandover done = await _send(request, key, token);
        _kept.settle(slot, key);
        return (request: request, handover: done);
      } on PosException catch (e) {
        final String? permission = _approvalFor(e);
        if (permission == null || prompts >= maxPrompts) {
          if (_settled(e, wasUnanswered: unanswered != null)) {
            _kept.settle(slot, key);
            if (e.reason == PosReasons.busy) _busy = sending;
          }
          rethrow;
        }
        // Refused before anything was written: without the approval it is over
        final ApprovalToken? granted = await approve(permission, e);
        if (granted == null) {
          _kept.settle(slot, key);
          throw PosApprovalCancelled(data: e.data);
        }
        token = granted.token;
      }
    }
  }

  static bool _same(CourierCashRequest? a, CourierCashRequest b) =>
      a != null &&
      a.amount == b.amount &&
      a.shiftUuid == b.shiftUuid &&
      a.note == b.note;

  static String? _approvalFor(PosException e) => switch (e) {
    PosApprovalRequired() => e.permission ?? PosPermissions.cashInOut,
    PosApprovalRejected()
        when e.reason == PosReasons.approvalExpired ||
            e.reason == PosReasons.approvalUsed =>
      PosPermissions.cashInOut,
    _ => null,
  };

  /// The refusals the server gives only after it has looked the key up and found nothing under it.
  static const Set<String> _afterTheKey = <String>{
    PosReasons.nothingToHandOver,
    PosReasons.exceedsDue,
    PosReasons.exceedsCredit,
    PosReasons.shiftClosed,
    'not_enough_cash',
    // Something else is written under it: sending it again never ends
    'key_used',
  };

  /// Whether the refusal says for certain that this confirmation wrote nothing.
  ///
  /// [wasUnanswered]: an earlier send of it may have reached the server, or be there still. Then only an answer from
  /// behind the server's record of keys counts. No connection, the session, a missing permission, the rate limit, a
  /// switched off feature, a shift of another branch and `busy` (the account may be held by that very send) come before.
  bool _settled(PosException e, {required bool wasUnanswered}) {
    if (e is PosApprovalRequired || e is PosApprovalRejected) return true;
    if (wasUnanswered) {
      return _afterTheKey.contains(e.reason) ||
          // Said of the sender before the key, of the manager who approved after it
          (e.reason == PosReasons.selfReceive && staffId != slot.courierId) ||
          // The same fields were refused the first time too
          e is PosValidationException;
    }
    if (e is PosOfflineUnavailable) return true;
    if (e.isNetworkError || e.isUnexpectedResponse) return false;
    final int? status = e.statusCode;
    return switch (status) {
      null || 408 => false,
      409 => e.reason != null,
      _ => status < 500 || status == 501,
    };
  }
}
