import 'dart:convert';

import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';

import '../../shell/lost_request_memory.dart';

/// Which way the money goes.
enum CourierCashDirection {
  /// The courier pays into the drawer.
  receive,

  /// The drawer pays the courier back.
  payout,
}

/// What the cashier confirmed. Its [shiftUuid] goes with it: a request sent again after a new shift was opened is still
/// the old shift's.
class CourierCashRequest {
  const CourierCashRequest({
    required this.amount,
    required this.shiftUuid,
    required this.courierName,
    this.note,
  });

  final PosMoney amount;
  final String shiftUuid;

  /// For the screen: the courier may be off the list when the unanswered request is shown again.
  final String courierName;
  final String? note;

  String get signature => jsonEncode(<String, Object?>{
    'amount': amount.toApiString(),
    'shift': shiftUuid,
    'note': note,
    'name': courierName,
  });

  static CourierCashRequest? fromSignature(String signature) {
    try {
      final PosJson j = PosJson.of(jsonDecode(signature));
      return CourierCashRequest(
        amount: j.money('amount'),
        shiftUuid: j.str('shift'),
        courierName: j.str('name'),
        note: j.strOrNull('note'),
      );
    } on FormatException {
      return null;
    }
  }
}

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
///   very request (key, body, approval); the server answers it from its record if it was done. It is kept in
///   [LostRequestMemory], so leaving the page does not lose it.
/// * `busy`: nothing was written. The same confirmation goes again with the same key; another amount is a new one.
/// * Any other refusal: nothing was written, the next confirmation is a new one.
class CourierCashAttempt {
  CourierCashAttempt({
    required this.direction,
    required this.courierId,
    required this._memory,
    required this._send,
    required this._newKey,
  });

  final CourierCashDirection direction;
  final int courierId;
  final LostRequestMemory _memory;
  final CourierCashSend _send;
  final String Function() _newKey;

  /// Manager PINs asked for one confirmation (an expired or used approval is asked again).
  static const int maxPrompts = 3;

  LostRequestEntry? _busy;
  Future<CourierCashDone>? _running;

  static String _prefix(CourierCashDirection direction) =>
      'courier.${direction.name}:';

  static String scopeOf(CourierCashDirection direction, int courierId) =>
      '${_prefix(direction)}$courierId';

  /// The couriers with an unanswered request in [direction].
  static Map<int, CourierCashRequest> unanswered(
    LostRequestMemory memory,
    CourierCashDirection direction,
  ) {
    final String prefix = _prefix(direction);
    final Map<int, CourierCashRequest> out = <int, CourierCashRequest>{};
    for (final String scope in memory.scopes) {
      if (!scope.startsWith(prefix)) continue;
      final int? id = int.tryParse(scope.substring(prefix.length));
      final CourierCashRequest? request = CourierCashRequest.fromSignature(
        memory.entry(scope)!.signature,
      );
      if (id != null && request != null) out[id] = request;
    }
    return out;
  }

  String get _scope => scopeOf(direction, courierId);

  /// The request nobody knows the end of; `null`: none.
  CourierCashRequest? get pending {
    final LostRequestEntry? e = _memory.entry(_scope);
    return e == null ? null : CourierCashRequest.fromSignature(e.signature);
  }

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
    final CourierCashRequest? unanswered = pending;
    final CourierCashRequest request = unanswered ?? wanted;
    final LostRequestEntry? kept = unanswered != null
        ? _memory.entry(_scope)
        : _busy?.signature == request.signature
        ? _busy
        : null;
    _busy = null;
    final String key = kept?.key ?? _newKey();
    String? token = kept?.token;
    LostRequestEntry entry() =>
        LostRequestEntry(signature: request.signature, key: key, token: token);
    for (var prompts = 0; ; prompts++) {
      // Before it goes out: whatever happens to the page or the answer, this is what is sent again
      _memory.put(_scope, entry());
      try {
        final PosCourierHandover done = await _send(request, key, token);
        _memory.remove(_scope);
        return (request: request, handover: done);
      } on PosException catch (e) {
        final String? permission = _approvalFor(e);
        if (permission == null || prompts >= maxPrompts) {
          if (_settled(e, wasUnanswered: unanswered != null)) {
            _memory.remove(_scope);
            if (e.reason == PosReasons.busy) _busy = entry();
          }
          rethrow;
        }
        // Refused before anything was written
        _memory.remove(_scope);
        final ApprovalToken? granted = await approve(permission, e);
        if (granted == null) throw PosApprovalCancelled(data: e.data);
        token = granted.token;
      }
    }
  }

  static String? _approvalFor(PosException e) => switch (e) {
    PosApprovalRequired() => e.permission ?? PosPermissions.cashInOut,
    PosApprovalRejected()
        when e.reason == PosReasons.approvalExpired ||
            e.reason == PosReasons.approvalUsed =>
      PosPermissions.cashInOut,
    _ => null,
  };

  /// Whether the refusal says for certain that this confirmation wrote nothing.
  ///
  /// [wasUnanswered]: an earlier send of it may have reached the server. Then only an answer from behind the server's
  /// record of keys counts: a till without a connection, the session, the rate limit or a switched off feature refuse
  /// before the server looks the key up.
  static bool _settled(PosException e, {required bool wasUnanswered}) {
    if (e is PosOfflineUnavailable) return !wasUnanswered;
    if (e.isNetworkError || e.isUnexpectedResponse) {
      return false;
    }
    if (e is PosApprovalRequired || e is PosApprovalRejected) return true;
    final int? status = e.statusCode;
    return switch (status) {
      null || 408 => false,
      409 => e.reason != null,
      401 || 403 || 429 || 501 => !wasUnanswered,
      _ => status < 500,
    };
  }
}
