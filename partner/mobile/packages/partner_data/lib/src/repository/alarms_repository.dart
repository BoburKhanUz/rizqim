import 'dart:async';

import '../alerts/alert_models.dart';
import '../api/partner_api.dart';
import '../api/partner_exception.dart';
import '../models/enums.dart';
import '../refresh/partner_refresher.dart';
import 'alarm_store.dart';

/// The alarm for the screens: what waits, what sounds, "Ko'rdim" and "only quiet here". An alarm of kind `accept` is
/// answered through the order (`orders.accept`, `orders.reject`).
class AlarmsRepository {
  AlarmsRepository(this._api, this._store, {required this.requestRead});

  final PartnerApi _api;
  final AlarmStore _store;
  final void Function() requestRead;

  String? _etag;

  /// Muted here, and the server has not said yet that it knows.
  final Set<int> _muteUnsent = <int>{};

  /// Of those, on their way now: a read that comes in between does not send them a second time.
  final Set<int> _muteSending = <int>{};
  bool _allowed = true;

  /// See [AlarmStore.open].
  List<OpenAlert> get open => _store.open;

  /// See [AlarmStore.sounding].
  List<OpenAlert> get sounding => _store.sounding;
  Stream<void> get changes => _store.changes;

  /// Answered, cancelled, run out, or simply not in the list any more: stop its sound and its notification.
  Stream<AlarmClosed> get closed => _store.closed;
  OpenAlert? ofOrder(String orderUuid) => _store.ofOrder(orderUuid);

  /// See [AlarmStore.called].
  void called(int alertId) => _store.called(alertId);
  bool isMuted(OpenAlert alert) => _store.isMuted(alert.id);

  /// `false`: the account may not answer orders (no `orders.manage`): it hears no alarm here.
  bool get allowed => _allowed;

  /// "Ko'rdim": the paid order was seen. [AlertAck.by] is who was first, also when that was somebody else.
  Future<AlertAck> seen(OpenAlert alert) async {
    try {
      final AlertAck ack = await _api.ack(alert.id);
      _store.close(alert.id, ack.version, ack.state);
      return ack;
    } on PartnerException catch (e) {
      if (e.failure == ApiFailure.refused) requestRead();
      rethrow;
    }
  }

  /// Quiet on this phone at once; the others ring on. The server hears of it now or with a later read, so this never
  /// fails.
  Future<void> mute(OpenAlert alert) async {
    _store.muteHere(alert.id);
    _muteUnsent.add(alert.id);
    await _sendMutes();
  }

  Future<void> _sendMutes() async {
    for (final int id in _muteUnsent.toList()) {
      // Signed out since, or another call has it under way
      if (!_muteUnsent.contains(id) || !_muteSending.add(id)) continue;
      try {
        await _api.mute(id);
        _muteUnsent.remove(id);
      } on PartnerException catch (e) {
        if (e.isTransient) return;
        _muteUnsent.remove(id);
      } finally {
        _muteSending.remove(id);
      }
    }
  }

  /// One read; throws what the request threw.
  Future<void> read({required bool unconditional}) async {
    final int request = _store.beginList();
    final AlertsAnswer answer;
    try {
      answer = await _api.alerts(etag: unconditional ? null : _etag);
    } on PartnerException catch (e) {
      if (e.isForbidden) {
        // No alarms for this account (a permission taken away, the app switched off): nothing may go on ringing
        _etag = null;
        _allowed = false;
        _store.applyList(request, const <OpenAlert>[]);
      }
      rethrow;
    }
    _allowed = true;
    final List<OpenAlert>? rows = answer.rows;
    if (rows == null) {
      // As this ETag's answer had it, which is applied already
      _store.confirm(request);
    } else if (_store.applyList(request, rows)) {
      _etag = answer.etag;
    }
    if (_muteUnsent.isNotEmpty) unawaited(_sendMutes());
  }

  /// `alert.closed` of the live channel.
  void onClosed(int alertId, int version, AlertState state) =>
      _store.close(alertId, version, state);

  void clear() {
    _etag = null;
    _allowed = true;
    _muteUnsent.clear();
    _store.clear();
  }

  static RefreshResult resultOf(PartnerException e) => switch (e.failure) {
    ApiFailure.sessionEnded ||
    ApiFailure.unauthorized => const RefreshResult.stop(),
    _ => RefreshResult.failed(retryAfter: e.retryAfter),
  };
}
