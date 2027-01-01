import 'dart:async';
import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';

import 'package:rizqim_api/rizqim_api.dart' show SecureKeyValueStore;

import '../api/idempotency_key.dart';
import '../api/partner_api.dart';
import '../api/partner_exception.dart';
import '../models/json.dart';
import '../models/stock_import.dart';
import '../stock/stock_desk.dart';

/// Taking goods into stock from photos of their paper (docs/STOCK_PHOTO.md): whether the store has it, one
/// [StockDesk] for each branch, and what the phone keeps of the work on it. Needs `stock.manage`.
class StockPhotoRepository {
  StockPhotoRepository(
    this._api,
    this._store, {
    required this._owner,
    required this._may,
    required this._changed,
    required this.forbidden,
    required this.now,
    this.timers = true,
    Random? random,
  }) : _random = random ?? Random.secure();

  final PartnerApi _api;
  final SecureKeyValueStore _store;

  final ({int user, int store})? Function() _owner;
  final bool Function() _may;

  /// The feature was switched on or off.
  final void Function() _changed;

  /// The person may not (any more) do this: what they may is read again.
  final void Function() forbidden;
  final DateTime Function() now;
  final bool timers;
  final Random _random;

  bool? _on;
  bool _front = true;
  final Map<int, StockDesk> _desks = <int, StockDesk>{};

  /// The store has the feature and the person may do it. Unknown (an older server, no answer yet) is no.
  bool get on => (_on ?? false) && _may();

  /// The server has said no, or the person may not.
  bool get isOff => _on == false;

  bool get isForeground => _front;

  /// The person and the store whatever is kept belongs to; `null`: not known yet.
  ({int user, int store})? get owner => _owner();

  /// The work of one branch: the tab and the pages over it look at the same one.
  StockDesk desk(int branchId) =>
      _desks[branchId] ??= StockDesk(this, _api, branchId);

  String newKey() => newIdempotencyKey(_random);

  /// Asked with every bootstrap. A question that fails takes nothing away that was there, and is no problem of the app.
  Future<void> readFeatures() async {
    if (!_may()) return _switch(false);
    try {
      _switch((await _api.features()).contains('stock_photo'));
    } on PartnerException catch (e) {
      // A route that is not there is an older server
      if (e.failure == ApiFailure.refused) _switch(false);
    }
  }

  void _switch(bool on) {
    if (on == _on) return;
    _on = on;
    for (final StockDesk d in _desks.values) {
      d.arm(anew: true);
    }
    _changed();
  }

  /// What a refusal says of the whole section.
  void heard(PartnerException e) {
    if (e.reasonCode == 'stock_photo_off') return _switch(false);
    if (e.isForbidden && e.reasonCode == null) forbidden();
  }

  Future<ReceiptPage> receipts(int branchId, {String? cursor}) =>
      _api.stockReceipts(branchId, cursor: cursor);

  void setForeground(bool value) {
    _front = value;
    for (final StockDesk d in _desks.values) {
      d.arm(anew: true);
    }
  }

  // --- what the phone keeps -----------------------------------------------------------------------------------------

  static const String _draftsKey = 'partner.stock_drafts.v1';

  Json? _drafts;
  Future<void>? _writing;
  bool _dirty = false;

  /// What was kept of the work in a branch; another person's or another store's is nobody's.
  Future<Json?> draft(int branchId) async {
    final ({int user, int store})? owner = _owner();
    if (owner == null) return null;
    if (_drafts == null) {
      Json? kept;
      try {
        kept = jsonOf(jsonDecode(await _store.read(_draftsKey) ?? 'null'));
      } on Object {
        // Unreadable: the corrections are typed again, nothing worse
      }
      final bool ours =
          kept?['user'] == owner.user && kept?['store'] == owner.store;
      _drafts ??= ours
          ? jsonOf(kept?['branches']) ?? <String, Object?>{}
          : <String, Object?>{};
      if (kept != null && !ours) {
        _dirty = true;
        unawaited(_writing ??= _write());
      }
    }
    return jsonOf(_drafts!['$branchId']);
  }

  /// Completes when it is on the disk.
  Future<void> keepDraft(int branchId, Json? draft) {
    final Json drafts = _drafts ??= <String, Object?>{};
    draft == null ? drafts.remove('$branchId') : drafts['$branchId'] = draft;
    _dirty = true;
    return _writing ??= _write();
  }

  Future<void> _write() async {
    while (_dirty) {
      _dirty = false;
      final ({int user, int store})? owner = _owner();
      final Json? drafts = _drafts;
      try {
        if (owner == null || drafts == null || drafts.isEmpty) {
          await _store.delete(_draftsKey);
        } else {
          await _store.write(
            _draftsKey,
            jsonEncode(<String, Object?>{
              'user': owner.user,
              'store': owner.store,
              'branches': drafts,
            }),
          );
        }
      } on Object {
        // The work goes on without a copy
      }
    }
    _writing = null;
  }

  /// The person is gone: nothing of theirs stays, on the disk either.
  void clear() {
    _on = null;
    for (final StockDesk d in _desks.values) {
      d.dispose();
    }
    _desks.clear();
    _drafts = <String, Object?>{};
    _dirty = true;
    _writing ??= _write();
    // The next person's are read anew
    unawaited(_writing!.whenComplete(() => _drafts = null));
  }

  Future<void> dispose() async {
    for (final StockDesk d in _desks.values) {
      d.dispose();
    }
    _desks.clear();
    await _writing;
  }
}

/// The photos of an import as they were fetched or sent, in the memory alone.
typedef StockPictures = Map<int, Uint8List>;
