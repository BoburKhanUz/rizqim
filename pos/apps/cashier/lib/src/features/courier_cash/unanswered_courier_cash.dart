import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_api/rizqim_api.dart';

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
    this.courierName,
    this.note,
  });

  final PosMoney amount;
  final String shiftUuid;

  /// For the screen, while the app runs: never written to the disk.
  final String? courierName;
  final String? note;
}

/// A request as it goes out, and goes out again.
class CourierCashSending {
  const CourierCashSending({
    required this.request,
    required this.key,
    this.token,
  });

  final CourierCashRequest request;

  /// The `Idempotency-Key`: the server keeps it with the movement for ever, one in the store whoever sends it.
  final String key;

  /// The manager's approval, a part of the request's body.
  final String? token;
}

/// One courier's receive or payout in one store.
@immutable
class CourierCashSlot {
  const CourierCashSlot(this.storeId, this.direction, this.courierId);

  final int storeId;
  final CourierCashDirection direction;
  final int courierId;

  /// The document's name: also of a damaged one it says whose it is.
  String get doc => '$storeId.${direction.name}.$courierId';

  static CourierCashSlot? tryParse(String doc) {
    final RegExpMatch? m = RegExp(r'^(\d+)\.(receive|payout)\.(\d+)$')
        .firstMatch(doc);
    final int? store = int.tryParse(m?.group(1) ?? '');
    final int? courier = int.tryParse(m?.group(3) ?? '');
    return store == null || courier == null
        ? null
        : CourierCashSlot(
            store,
            CourierCashDirection.values.byName(m!.group(2)!),
            courier,
          );
  }

  @override
  bool operator ==(Object other) =>
      other is CourierCashSlot && other.doc == doc;

  @override
  int get hashCode => doc.hashCode;
}

/// The couriers' movements nobody knows the end of. Unlike `LostRequestMemory` (a bill's payment, a sync error: gone with
/// the app and with the person) these stay until the server settles them: over a restart, another cashier, a new shift
/// and another store on the device, whose people never see them.
///
/// One document each through [SyncStorage] (`fsync` before the request goes out), in a folder of its own: the offline
/// journal deletes its documents when the terminal is disconnected. A document holds the key, the sum, the shift's uuid,
/// the courier's id and the kind. The note and the manager's approval, which the server compares when the same person
/// sends again within a day, are in the secure storage; without them any other person can still settle it.
///
/// Only the couriers' own screens and the shift page's notice use it: nothing of a payment, an X, a close or a Z does.
class UnansweredCourierCash extends ChangeNotifier {
  /// [storage] `null`: kept for the run of the app only (tests).
  UnansweredCourierCash({
    this._storage,
    this._secrets,
    this.patience = const Duration(seconds: 2),
  });

  final SyncStorage? _storage;
  final SecureKeyValueStore? _secrets;

  /// How long the disk is waited for; after it the till goes on without.
  final Duration patience;

  final Map<CourierCashSlot, CourierCashSending> _open =
      <CourierCashSlot, CourierCashSending>{};
  final Set<CourierCashSlot> _damaged = <CourierCashSlot>{};
  final Set<CourierCashSlot> _notOnDisk = <CourierCashSlot>{};
  Future<void>? _loading;
  Future<void>? _writing;
  bool _loadFailed = false;

  /// The disk could not be read: there may be a movement nobody sees.
  bool get loadFailed => _loadFailed;

  static String _secretKey(CourierCashSlot slot) => 'courier_cash.${slot.doc}';

  /// Reads the disk, once; again after a failure. Never throws and never waits long.
  Future<void> load() => _loading ??= () async {
    try {
      await _load().timeout(patience);
      _loadFailed = false;
    } on Object {
      _loadFailed = true;
      _loading = null;
    }
    notifyListeners();
  }();

  Future<void> _load() async {
    final SyncStorage? storage = _storage;
    if (storage == null) return;
    for (final String doc in await storage.docKeys()) {
      final CourierCashSlot? slot = CourierCashSlot.tryParse(doc);
      if (slot == null || _open.containsKey(slot)) continue;
      CourierCashSending? kept;
      try {
        final String? text = await storage.readDoc(doc);
        if (text == null) continue; // settled meanwhile
        kept = await _read(slot, text);
      } on Object {
        kept = null;
      }
      // Sent (or settled) while the disk was read: what the app knows is newer
      if (_open.containsKey(slot)) continue;
      if (kept == null) {
        _damaged.add(slot);
      } else {
        _open[slot] = kept;
      }
    }
  }

  /// Throws on whatever is not exactly what [_write] wrote.
  Future<CourierCashSending> _read(CourierCashSlot slot, String text) async {
    final int cut = text.indexOf(' ');
    final String json = text.substring(cut + 1);
    if (cut < 0 || text.substring(0, cut) != crc32Hex(json)) {
      throw const FormatException('checksum');
    }
    final PosJson j = PosJson.of(jsonDecode(json));
    final String key = j.str('key');
    final PosMoney amount = j.money('amount');
    if (key.isEmpty || !amount.isPositive) throw const FormatException('empty');
    String? note;
    String? token;
    try {
      final String? secret = await _secrets
          ?.read(_secretKey(slot))
          .timeout(patience ~/ 2);
      final PosJson? more = secret == null
          ? null
          : PosJson.of(jsonDecode(secret));
      if (more?.strOrNull('key') == key) {
        note = more!.strOrNull('note');
        token = more.strOrNull('token');
      }
    } on Object {
      // Sent without them
    }
    return CourierCashSending(
      request: CourierCashRequest(
        amount: amount,
        shiftUuid: j.str('shift'),
        note: note,
      ),
      key: key,
      token: token,
    );
  }

  CourierCashSending? operator [](CourierCashSlot slot) => _open[slot];

  /// The couriers with an unanswered movement.
  Map<int, CourierCashSending> of(
    int storeId,
    CourierCashDirection direction,
  ) => <int, CourierCashSending>{
    for (final MapEntry<CourierCashSlot, CourierCashSending> e in _open.entries)
      if (e.key.storeId == storeId && e.key.direction == direction)
        e.key.courierId: e.value,
  };

  /// The couriers with one that cannot be read any more: what it was is not known, so a person has to look.
  Set<int> damagedOf(int storeId, CourierCashDirection direction) => <int>{
    for (final CourierCashSlot s in _damaged)
      if (s.storeId == storeId && s.direction == direction) s.courierId,
  };

  /// The disk did not take it: it lives as long as the app does.
  bool onDisk(CourierCashSlot slot) => !_notOnDisk.contains(slot);

  /// Before it goes out. Kept at once in the app, then on the disk; a disk that fails or hangs does not stop it.
  Future<void> put(CourierCashSlot slot, CourierCashSending sending) async {
    _open[slot] = sending;
    _damaged.remove(slot);
    notifyListeners();
    final SyncStorage? storage = _storage;
    if (storage == null) return;
    final bool written = await _toDisk(() => _write(storage, slot, sending));
    written ? _notOnDisk.remove(slot) : _notOnDisk.add(slot);
  }

  Future<void> _write(
    SyncStorage storage,
    CourierCashSlot slot,
    CourierCashSending s,
  ) async {
    if (s.request.note != null || s.token != null) {
      try {
        await _secrets
            ?.write(
              _secretKey(slot),
              jsonEncode(<String, Object?>{
                'key': s.key,
                'note': s.request.note,
                'token': s.token,
              }),
            )
            .timeout(patience ~/ 2);
      } on Object {
        // The movement itself is what counts
      }
    }
    final String json = jsonEncode(<String, Object?>{
      'key': s.key,
      'amount': s.request.amount.toApiString(),
      'shift': s.request.shiftUuid,
    });
    await storage.writeDoc(slot.doc, '${crc32Hex(json)} $json');
  }

  /// Settled. Only the movement of [key]: a late answer to an earlier one does not take a newer one away. A disk that
  /// fails here leaves it to be sent once more, which the server answers from its record.
  void settle(CourierCashSlot slot, String key) {
    if (_open[slot]?.key == key) _forget(slot);
  }

  /// A person looked and says so: a damaged one, or one the server cannot find a place for.
  void dismiss(CourierCashSlot slot) => _forget(slot);

  void _forget(CourierCashSlot slot) {
    _open.remove(slot);
    _damaged.remove(slot);
    _notOnDisk.remove(slot);
    final SyncStorage? storage = _storage;
    if (storage != null) {
      unawaited(
        _toDisk(() async {
          await storage.deleteDoc(slot.doc);
          await _secrets?.delete(_secretKey(slot));
        }),
      );
    }
    notifyListeners();
  }

  /// One after another, so that a write given up on never lands after the delete that follows it.
  Future<bool> _toDisk(Future<void> Function() body) {
    final Future<void>? before = _writing;
    final Future<bool> run = () async {
      if (before != null) await before;
      try {
        await body();
        return true;
      } on Object {
        return false;
      }
    }();
    _writing = run;
    unawaited(
      run.whenComplete(() {
        if (identical(_writing, run)) _writing = null;
      }),
    );
    return run.timeout(patience, onTimeout: () => false);
  }
}
