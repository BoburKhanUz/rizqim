import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:pos_sync/pos_sync.dart' show FileSyncStorage, SyncStorage;

import '../models/enums.dart';
import '../models/json.dart';
import 'journal_codec.dart';
import 'journal_lock.dart';

/// Whose journal entries these are: the courier in one store. Another courier on the same phone, or the same person
/// in another store, is another owner: their entries wait untouched until they sign in again.
class CourierOwner {
  const CourierOwner({required this.storeId, required this.courierId});

  static CourierOwner? parse(Object? key) {
    if (key is! String) return null;
    final List<String> parts = key.split(':');
    if (parts.length != 2) return null;
    final int? store = int.tryParse(parts[0]);
    final int? courier = int.tryParse(parts[1]);
    if (store == null || courier == null) return null;
    return CourierOwner(storeId: store, courierId: courier);
  }

  /// 0: RIZQIM's own courier, who has no store.
  final int storeId;
  final int courierId;

  bool get isFleet => storeId == 0;

  String get key => '$storeId:$courierId';

  @override
  bool operator ==(Object other) => other is CourierOwner && other.key == key;

  @override
  int get hashCode => key.hashCode;

  @override
  String toString() => 'CourierOwner($key)';
}

/// The server's final answer to one op.
class ActionOutcome {
  const ActionOutcome({
    required this.statusCode,
    required this.at,
    this.reasonCode,
    this.data,
    this.closedHere = false,
  });

  /// `applied`, `duplicate` or `rejected` as written.
  final String statusCode;
  final String? reasonCode;

  /// `wait_s`, `attempts_left`, `due`.
  final Json? data;

  /// When the phone learned it (device clock).
  final DateTime at;

  /// The app gave up on the action itself (`validation`, `unknown_status`): the server holds nothing of it, so what
  /// the courier entered ([QueuedAction.payload]) stays until they have seen the issue.
  final bool closedHere;

  SyncStatus get status => SyncStatus.parse(statusCode);
  bool get isRejected => !status.isDone;
  SyncRejectReason? get reason =>
      reasonCode == null ? null : SyncRejectReason.parse(reasonCode);

  Json toJson(String opId) => <String, Object?>{
    'op_id': opId,
    'status': statusCode,
    'reason': reasonCode,
    'data': data,
    if (closedHere) 'closed_here': true,
  };
}

/// The same action of the delivery was pressed before with other content (another code, another reason) and may have
/// reached the server: it cannot be changed any more. Nothing was written; [action] still waits as it is.
class ActionAlreadySentException implements Exception {
  const ActionAlreadySentException(this.action);

  final QueuedAction action;

  @override
  String toString() => 'ActionAlreadySentException($action)';
}

/// One action of the courier in the journal: pressed once, one `op_id` for ever.
class QueuedAction {
  QueuedAction({
    required this.ownerKey,
    required this.opId,
    required this.seq,
    required this.typeCode,
    required this.deliveryUuid,
    required this.orderCode,
    required this.occurredAt,
    required this.skewMs,
    required this.offline,
    required this.payload,
    this.staleReported = false,
  });

  final String ownerKey;
  final String opId;
  final int seq;
  final String typeCode;
  final String deliveryUuid;

  /// The order's short code, to name the action in the list of issues (not personal data).
  final String? orderCode;

  /// When the courier pressed, by the phone's clock.
  final DateTime occurredAt;

  /// Server time minus phone time as known when the courier pressed; `null`: not known then.
  final int? skewMs;

  /// The courier went on without the server's word: pressed without a connection, or the first attempt ended without
  /// a final answer ([CourierActionQueue.markOffline]). Only ever goes from `false` to `true`; nothing else of an op
  /// that was put into a request changes.
  bool offline;

  /// The op's payload. Holds the confirmation code and the courier's note only while the op waits: emptied the moment
  /// the server's final answer is written, or, when the app closed the op itself, once the courier has seen it.
  Json payload;

  /// It was put into a request, or may have been (read from the disk after a restart): its content is fixed.
  bool maybeSent = false;

  /// New content is being written: not to be sent in this moment.
  bool changing = false;

  /// New content was refused, but the disk may hold it: not to be sent before the file was written anew, or after a
  /// restart the same op would go out with the other content.
  bool contentUnsure = false;
  ActionOutcome? outcome;
  bool acknowledged = false;
  bool staleReported;

  /// This run only: answers with a status this build does not know.
  int unknownAnswers = 0;

  CourierOpType get type => CourierOpType.parse(typeCode);
  bool get isPending => outcome == null;

  /// Rejected and not yet seen by the courier.
  bool get isIssue => outcome != null && outcome!.isRejected && !acknowledged;

  /// [occurredAt] in the server's time, with [fallbackSkew] when the skew was not known at the press.
  DateTime occurredAtServer(Duration? fallbackSkew) => occurredAt.add(
    skewMs != null
        ? Duration(milliseconds: skewMs!)
        : fallbackSkew ?? Duration.zero,
  );

  Json _record() => <String, Object?>{
    'v': CourierActionQueue.formatVersion,
    'k': 'op',
    'owner': ownerKey,
    'op_id': opId,
    'seq': seq,
    'type': typeCode,
    'delivery': deliveryUuid,
    'order_code': orderCode,
    'at': isoUtc(occurredAt),
    'skew_ms': skewMs,
    'offline': offline,
    if (staleReported) 'stale': true,
    'payload': payload,
  };

  @override
  String toString() => 'QueuedAction($seq $typeCode $deliveryUuid)';
}

/// The courier's actions on the disk: an append-only journal, one line per fact, every line with a checksum and
/// `fsync`ed before the press is acknowledged (the `pos_sync` file journal underneath).
///
/// * Entries belong to a [CourierOwner]; signing out removes nothing, another courier's entries are never sent under
///   someone else's token.
/// * A torn last line (power loss in the middle of a write) is cut off; a damaged line in the middle is skipped and
///   counted ([damagedLines]); a record of a newer format is kept as it is ([foreignLines]) and never sent or dropped.
/// * `seq` grows for the whole phone and never repeats, also after a compaction or a restart.
/// * After a failed `fsync` the system may drop the line although it can be read back: from then on nothing is
///   acknowledged before the whole file was written anew.
/// * One opener at a time ([JournalInUseException]), for as long as the journal is open.
/// * Privacy: an entry holds the delivery's uuid, the order's short code, the type, the time and the payload
///   (coordinates; for `delivered` the customer's code, for `failed` the courier's note). No phone and no address,
///   ever. The payload is emptied by a compaction as soon as the server's final answer is written; an applied op
///   leaves the file altogether, a rejected one stays (without payload; with it when the app closed the op itself)
///   until the courier has seen it.
class CourierActionQueue {
  CourierActionQueue._(this.storage, this._clock, this._random, this._lock);

  /// The journal's format. 0: bare JSON lines with `courier`, `store`, `id` (still read). 1: checksummed lines.
  static const int formatVersion = 1;

  /// Throws [JournalInUseException] when the journal on this disk is open already (nothing is changed then).
  static Future<CourierActionQueue> open(
    SyncStorage storage, {
    DateTime Function()? clock,
    Random? random,
  }) async {
    final JournalLock? lock = storage is FileSyncStorage
        ? await JournalLock.acquire(storage.directory)
        : null;
    final CourierActionQueue q = CourierActionQueue._(
      storage,
      clock ?? DateTime.now,
      random,
      lock,
    );
    try {
      await q._load();
    } on Object {
      await lock?.release();
      rethrow;
    }
    return q;
  }

  final SyncStorage storage;
  final DateTime Function() _clock;
  final Random? _random;
  final JournalLock? _lock;

  final Map<String, QueuedAction> _actions = <String, QueuedAction>{};
  final List<String> _foreign = <String>[];
  int _lastSeq = 0;

  /// A write failed: what is in the file may not be on the disk, and may end in half a line. Until the file was
  /// written anew no line is added to it.
  bool _unsure = false;
  bool _needsCompaction = false;
  Future<void> _tail = Future<void>.value();

  /// Lines cut off the end on open (a write that the power loss tore).
  int tornLines = 0;

  /// Unreadable lines in the middle of the file (skipped).
  int damagedLines = 0;

  /// Lines of a format this build does not know: kept in the file.
  int get foreignLines => _foreign.length;

  List<QueuedAction> get _sorted =>
      _actions.values.toList()
        ..sort((QueuedAction a, QueuedAction b) => a.seq.compareTo(b.seq));

  /// Waiting for the server, in `seq` order.
  List<QueuedAction> pending(CourierOwner owner) => <QueuedAction>[
    for (final QueuedAction a in _sorted)
      if (a.isPending && a.ownerKey == owner.key) a,
  ];

  /// Everyone's waiting actions (the 72-hour report, the sign-out warning).
  List<QueuedAction> get pendingAll => <QueuedAction>[
    for (final QueuedAction a in _sorted)
      if (a.isPending) a,
  ];

  /// Rejected actions the courier has not seen yet, oldest first.
  List<QueuedAction> issues(CourierOwner owner) => <QueuedAction>[
    for (final QueuedAction a in _sorted)
      if (a.isIssue && a.ownerKey == owner.key) a,
  ];

  QueuedAction? action(String opId) => _actions[opId];

  /// The waiting action of this kind for this delivery.
  QueuedAction? findPending(
    CourierOwner owner,
    String deliveryUuid,
    CourierOpType type,
  ) {
    for (final QueuedAction a in pending(owner)) {
      if (a.deliveryUuid == deliveryUuid && a.type == type) return a;
    }
    return null;
  }

  /// Waiting actions older than [age] by the phone's clock that were not reported yet (any owner).
  List<QueuedAction> staleUnreported(Duration age) {
    final DateTime limit = _clock().subtract(age);
    return <QueuedAction>[
      for (final QueuedAction a in pendingAll)
        if (!a.staleReported && a.occurredAt.isBefore(limit)) a,
    ];
  }

  /// Writes the action to the disk and returns once it is safe there. Throws when the disk refused it (the action
  /// does not exist then: the screen tells the courier to press again).
  ///
  /// While the same action of this owner still waits, pressing again (a double tap) gives that one back: the same
  /// `op_id`, never a second. A new `op_id` is only made after the server's final answer (docs/PHASE7_PLAN.md 7.2).
  /// Pressed again with other content (another code, reason, note), the waiting action takes the new content if it was
  /// never put into a request; otherwise [ActionAlreadySentException]. Where the phone was and how often the courier
  /// called ([_measured]) is no other content: the first press counts.
  Future<QueuedAction> enqueue({
    required CourierOwner owner,
    required CourierOpType type,
    required String deliveryUuid,
    required Json payload,
    required bool offline,
    String? orderCode,
    int? skewMs,
  }) => _serial(() async {
    final QueuedAction? waiting = findPending(owner, deliveryUuid, type);
    if (waiting != null) {
      if (_contentOf(waiting.payload) == _contentOf(payload)) return waiting;
      if (waiting.maybeSent) throw ActionAlreadySentException(waiting);
      await _replaceContent(waiting, payload);
      return waiting;
    }
    final Duration skew = Duration(milliseconds: skewMs ?? 0);
    DateTime at = _clock().toUtc();
    // The phone's clock went back since the last press: the presses keep their order in time as well
    for (final QueuedAction a in _actions.values) {
      if (!a.isPending ||
          a.ownerKey != owner.key ||
          (a.skewMs == null) != (skewMs == null)) {
        continue;
      }
      final DateTime before = a.occurredAtServer(null);
      if (!before.isBefore(at.add(skew))) {
        at = before.add(const Duration(milliseconds: 1)).subtract(skew);
      }
    }
    final QueuedAction a = QueuedAction(
      ownerKey: owner.key,
      opId: uuidV7(_clock(), _random),
      seq: _nextSeq(),
      typeCode: type.code,
      deliveryUuid: deliveryUuid,
      orderCode: orderCode,
      occurredAt: at,
      skewMs: skewMs,
      offline: offline,
      payload: payload,
    );
    // Taken even when the write fails: the line may be on the disk after all
    _lastSeq = a.seq;
    await _append(a._record());
    _actions[a.opId] = a;
    if (_needsCompaction) await _compact();
    return a;
  });

  static const Set<String> _measured = <String>{
    'lat',
    'lng',
    'acc',
    'far',
    'call_attempts',
  };

  static String _contentOf(Json payload) => jsonEncode(<Object?>[
    for (final String k in payload.keys.toList()..sort())
      if (!_measured.contains(k) && payload[k] != null)
        <Object?>[k, payload[k]],
  ]);

  /// The whole file is written, so that nothing of the old content stays. On an error the old content counts.
  Future<void> _replaceContent(QueuedAction a, Json payload) async {
    final Json before = a.payload;
    a
      ..changing = true
      ..payload = payload;
    try {
      await _rewrite();
    } on Object {
      final String line = encodeLine(a._record());
      a.payload = before;
      _needsCompaction = true;
      try {
        a.contentUnsure = (await storage.readLines()).contains(line);
      } on Object {
        a.contentUnsure = true;
      }
      if (a.contentUnsure) await _compact();
      rethrow;
    } finally {
      a.changing = false;
    }
  }

  /// These waiting actions go out as `offline: true` from now on. Holds in this process also when the disk refuses the
  /// line; a new process marks everything that waits anyway (`CourierStore`).
  Future<void> markOffline(Iterable<String> opIds) async {
    final List<String> ids = <String>[
      for (final String id in opIds)
        if (_actions[id] case QueuedAction(isPending: true, offline: false)) id,
    ];
    if (ids.isEmpty) return;
    for (final String id in ids) {
      _actions[id]!.offline = true;
    }
    try {
      await _serial(
        () => _append(<String, Object?>{
          'v': formatVersion,
          'k': 'offline',
          'ops': ids,
        }),
      );
    } on Object {
      _needsCompaction = true;
    }
  }

  /// Writes the server's final answers (one line for the batch), then empties the payloads on the disk.
  Future<void> recordOutcomes(Map<String, ActionOutcome> outcomes) =>
      _serial(() async {
        final Map<String, ActionOutcome> known = <String, ActionOutcome>{
          for (final MapEntry<String, ActionOutcome> e in outcomes.entries)
            if (_actions[e.key]?.isPending ?? false) e.key: e.value,
        };
        if (known.isEmpty) return;
        await _append(<String, Object?>{
          'v': formatVersion,
          'k': 'res',
          'at': isoUtc(_clock()),
          'r': <Json>[
            for (final MapEntry<String, ActionOutcome> e in known.entries)
              e.value.toJson(e.key),
          ],
        });
        for (final MapEntry<String, ActionOutcome> e in known.entries) {
          final QueuedAction a = _actions[e.key]!..outcome = e.value;
          if (!e.value.closedHere) a.payload = <String, Object?>{};
        }
        await _compact();
      });

  /// The courier has seen the rejected action: it leaves the journal.
  Future<void> acknowledge(String opId) => _serial(() async {
    final QueuedAction? a = _actions[opId];
    if (a == null || a.isPending) return;
    await _append(<String, Object?>{
      'v': formatVersion,
      'k': 'ack',
      'op_id': opId,
    });
    a.acknowledged = true;
    await _compact();
  });

  /// These waiting actions were reported as older than 72 hours: reported once.
  Future<void> markStaleReported(Iterable<String> opIds) => _serial(() async {
    final List<String> ids = <String>[
      for (final String id in opIds)
        if (_actions[id] != null) id,
    ];
    if (ids.isEmpty) return;
    await _append(<String, Object?>{
      'v': formatVersion,
      'k': 'stale',
      'ops': ids,
    });
    for (final String id in ids) {
      _actions[id]!.staleReported = true;
    }
  });

  // --- the file --------------------------------------------------------------------------------------------------

  Future<T> _serial<T>(Future<T> Function() body) {
    final Completer<void> done = Completer<void>();
    final Future<void> before = _tail;
    _tail = done.future;
    return before
        .then((_) {
          if (_closed) throw StateError('the journal is closed');
          return body();
        })
        .whenComplete(done.complete);
  }

  /// Strictly growing for the phone. Starts from the seconds since 2026, so a phone whose journal file was lost
  /// (storage cleared) does not start again below what the server has already seen from it.
  int _nextSeq() {
    final int floor = _clock().toUtc().difference(DateTime.utc(2026)).inSeconds;
    return max(_lastSeq + 1, floor);
  }

  Future<void> _append(Json record) async {
    final String line = encodeLine(record);
    if (!_unsure) {
      try {
        return await storage.appendLine(line);
      } on Object {
        _unsure = true;
        // Whatever it left in the file goes with the next clean-up
        _needsCompaction = true;
        // In the file, but its fsync failed: it can be read back now and still be gone after a power loss. It counts
        // only when the whole file can be written
        bool landed = false;
        try {
          landed = (await storage.readLines()).contains(line);
        } on Object {
          landed = false;
        }
        if (!landed) rethrow;
      }
    }
    await _rewrite(line);
  }

  Future<void> _load() async {
    final List<String> lines = await storage.readLines();
    if (lines.isEmpty) return;
    for (var i = 0; i < lines.length; i++) {
      final String line = lines[i];
      if (line.isEmpty) continue;
      final Json? record = decodeLine(line);
      if (record == null) {
        if (i == lines.length - 1 || lines[i + 1].isEmpty) {
          tornLines++;
        } else {
          damagedLines++;
        }
      } else if (!_apply(_upgrade(record))) {
        _foreign.add(line);
      }
    }
    // Written anew on every start: a torn tail (or a last line without its line end) must not stay, the next line
    // would stick to it; and what a failed clean-up left behind goes now
    await _compact();
    if (_needsCompaction) _unsure = true;
  }

  /// Format 0 → 1.
  static Json _upgrade(Json r) {
    if (r.containsKey('v')) return r;
    final Json u = <String, Object?>{...r, 'v': 1};
    if (r['k'] == 'op') {
      u['owner'] = '${r['store']}:${r['courier']}';
      u['op_id'] = r['id'];
    } else if (r['k'] == 'done') {
      u['k'] = 'res';
      u['r'] = <Json>[
        <String, Object?>{
          'op_id': r['id'],
          'status': r['status'],
          'reason': r['reason'],
          'data': null,
        },
      ];
    }
    return u;
  }

  /// `false`: not a record this build understands.
  bool _apply(Json r) {
    if ((intOf(r['v']) ?? 0) > formatVersion) return false;
    switch (r['k']) {
      case 'op':
        final String? opId = stringOf(r['op_id']);
        final String? owner = stringOf(r['owner']);
        final String? delivery = stringOf(r['delivery']);
        final int? seq = intOf(r['seq']);
        final DateTime? at = timeOf(r['at']);
        if (opId == null ||
            owner == null ||
            delivery == null ||
            seq == null ||
            at == null) {
          return false;
        }
        _lastSeq = max(_lastSeq, seq);
        _actions.putIfAbsent(
          opId,
          () => QueuedAction(
            ownerKey: owner,
            opId: opId,
            seq: seq,
            typeCode: stringOf(r['type']) ?? '',
            deliveryUuid: delivery,
            orderCode: stringOf(r['order_code']),
            occurredAt: at,
            skewMs: intOf(r['skew_ms']),
            offline: boolOf(r['offline'], orElse: true),
            payload: jsonOf(r['payload']) ?? <String, Object?>{},
            staleReported: boolOf(r['stale']),
          )..maybeSent = true,
        );
        return true;
      case 'res':
        for (final Json o in jsonListOf(r['r'])) {
          final QueuedAction? a = _actions[stringOf(o['op_id'])];
          if (a == null) continue;
          a.outcome ??= ActionOutcome(
            statusCode: stringOf(o['status']) ?? '',
            reasonCode: stringOf(o['reason']),
            data: jsonOf(o['data']),
            at: timeOf(r['at']) ?? _clock(),
            closedHere: boolOf(o['closed_here']),
          );
          if (!a.outcome!.closedHere) a.payload = <String, Object?>{};
        }
        return true;
      case 'offline':
        for (final String id in stringsOf(r['ops'])) {
          _actions[id]?.offline = true;
        }
        return true;
      case 'stale':
        for (final String id in stringsOf(r['ops'])) {
          _actions[id]?.staleReported = true;
        }
        return true;
      case 'ack':
        _actions[stringOf(r['op_id'])]?.acknowledged = true;
        return true;
      case 'seq':
        _lastSeq = max(_lastSeq, intOf(r['n']) ?? 0);
        return true;
      default:
        return false;
    }
  }

  /// [_rewrite] as a clean-up: a failure leaves the journal as it was; the next write tries again.
  Future<void> _compact() async {
    try {
      await _rewrite();
    } on Object {
      _needsCompaction = true;
    }
  }

  /// Rewrites the file (temporary file + rename: the old or the new one, never half): waiting actions whole, rejected
  /// unseen ones as they are kept, nothing of the finished ones; then the line [more], if any.
  Future<void> _rewrite([String? more]) async {
    final List<QueuedAction> keep = <QueuedAction>[
      for (final QueuedAction a in _sorted)
        if (a.isPending || a.isIssue) a,
    ];
    final List<String> lines = <String>[
      encodeLine(<String, Object?>{
        'v': formatVersion,
        'k': 'seq',
        'n': _lastSeq,
      }),
      ..._foreign,
    ];
    for (final QueuedAction a in keep) {
      lines.add(encodeLine(a._record()));
      if (!a.isPending) {
        lines.add(
          encodeLine(<String, Object?>{
            'v': formatVersion,
            'k': 'res',
            'at': isoUtc(a.outcome!.at),
            'r': <Json>[a.outcome!.toJson(a.opId)],
          }),
        );
      }
    }
    if (more != null) lines.add(more);
    await storage.replaceLines(lines);
    _needsCompaction = false;
    _unsure = false;
    for (final QueuedAction a in keep) {
      a.contentUnsure = false;
    }
    _actions
      ..clear()
      ..addEntries(
        keep.map((QueuedAction a) => MapEntry<String, QueuedAction>(a.opId, a)),
      );
  }

  /// Tries the clean-up again when the last one failed (a finished action's payload must not stay on the disk).
  Future<void> tidy() async {
    if (_needsCompaction) await _serial(_compact);
  }

  /// Whether a finished action's payload may still be on the disk (the last compaction failed).
  bool get compactionPending => _needsCompaction;

  bool _closed = false;

  /// Waits for the write under way; nothing is written after it (an answer that comes late must not overwrite the
  /// file of the queue opened next).
  Future<void> close() async {
    _closed = true;
    await _tail;
    final SyncStorage s = storage;
    if (s is FileSyncStorage) await s.close();
    await _lock?.release();
  }
}
