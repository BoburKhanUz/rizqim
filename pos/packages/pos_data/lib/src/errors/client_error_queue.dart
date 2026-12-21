import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'client_error_scrub.dart';

/// One queued error (already scrubbed). [batchKey] is set when the entry first went into a batch, so a retry of the
/// same batch (after a lost answer, or after a restart) reuses the same `Idempotency-Key`.
class ClientErrorEntry {
  ClientErrorEntry({
    required this.at,
    required this.type,
    required this.message,
    required this.fingerprint,
    this.stack,
    this.path,
    this.context = const <String, Object?>{},
    this.batchKey,
  });

  factory ClientErrorEntry.fromJson(Map<String, Object?> j) => ClientErrorEntry(
    at: j['at']! as int,
    type: j['type']! as String,
    message: j['message']! as String,
    fingerprint: j['fp']! as String,
    stack: j['stack'] as String?,
    path: j['path'] as String?,
    context:
        (j['ctx'] as Map?)?.cast<String, Object?>() ??
        const <String, Object?>{},
    batchKey: j['bk'] as String?,
  );

  final int at;
  final String type;
  final String message;
  final String fingerprint;
  final String? stack;
  final String? path;
  final Map<String, Object?> context;
  String? batchKey;

  Map<String, Object?> toJson() => <String, Object?>{
    'at': at,
    'type': type,
    'message': message,
    'fp': fingerprint,
    'stack': ?stack,
    'path': ?path,
    if (context.isNotEmpty) 'ctx': context,
    'bk': ?batchKey,
  };

  /// Body of one report for `POST /pos/client-errors`.
  Map<String, Object?> toReport({
    required String app,
    String? release,
    String? platform,
  }) => <String, Object?>{
    'app': app,
    'type': type,
    'message': message,
    'stack': ?stack,
    'release': ?release,
    'platform': ?platform,
    'path': ?path,
    if (context.isNotEmpty) 'context': context,
  };

  /// Shrinks the stack (then the message) until the encoded entry fits [maxEntryBytes].
  ClientErrorEntry fitted() {
    var s = stack;
    var m = message;
    ClientErrorEntry make() => ClientErrorEntry(
      at: at,
      type: type,
      message: m,
      fingerprint: fingerprint,
      stack: s,
      path: path,
      context: context,
      batchKey: batchKey,
    );
    var e = make();
    while (utf8.encode(jsonEncode(e.toJson())).length > maxEntryBytes) {
      if (s != null && s.length > 200) {
        s = s.substring(0, (s.length * 0.7).floor());
      } else if (s != null) {
        s = null;
      } else if (m.length > 100) {
        m = m.substring(0, m.length ~/ 2);
      } else {
        break;
      }
      e = make();
    }
    return e;
  }
}

/// Small on-disk queue of [ClientErrorEntry] (`client_errors.json`). At most [capacity] entries, the oldest dropped.
/// Every operation swallows its own failures: a broken disk never reaches the app.
class ClientErrorQueue {
  ClientErrorQueue({
    this.file,
    this.capacity = 50,
    this.writeDelay = const Duration(milliseconds: 500),
  });

  /// Bursts of [add] within this delay produce one write.
  final Duration writeDelay;

  /// `null` keeps the queue in memory only (until the app folder is known).
  File? file;
  final int capacity;

  final List<ClientErrorEntry> _entries = <ClientErrorEntry>[];
  Future<void> _writing = Future<void>.value();
  bool _loaded = false;
  bool _dirty = false;

  /// Number of writes started (tests).
  int writes = 0;
  Timer? _writeTimer;

  List<ClientErrorEntry> get entries =>
      List<ClientErrorEntry>.unmodifiable(_entries);
  int get length => _entries.length;
  bool get isEmpty => _entries.isEmpty;

  /// Reads the file once; entries queued in memory meanwhile stay after the stored ones.
  Future<void> load() async {
    if (_loaded) return;
    try {
      final File? f = file;
      if (f == null || !await f.exists()) return;
      final Object? raw = jsonDecode(await f.readAsString());
      final List<ClientErrorEntry> stored = <ClientErrorEntry>[];
      if (raw is Map && raw['entries'] is List) {
        for (final Object? e in raw['entries'] as List<Object?>) {
          try {
            if (e is Map) {
              stored.add(ClientErrorEntry.fromJson(e.cast<String, Object?>()));
            }
          } on Object {
            // a damaged line is skipped
          }
        }
      }
      _entries.insertAll(0, stored);
      _trim();
    } on Object {
      // unreadable file: start empty
    } finally {
      _loaded = true;
      if (_entries.isNotEmpty) _persist();
    }
  }

  void add(ClientErrorEntry entry) {
    _entries.add(entry.fitted());
    _trim();
    _persist();
  }

  void removeWhere(bool Function(ClientErrorEntry) test) {
    _entries.removeWhere(test);
    _persist();
  }

  /// Stamps entries (a batch's key) and saves.
  void stamp(Iterable<ClientErrorEntry> batch, String key) {
    for (final ClientErrorEntry e in batch) {
      e.batchKey = key;
    }
    // the key must be on disk before the request goes out (a retry after a restart reuses it)
    _persist(immediately: true);
  }

  /// Drops the oldest entries over [capacity]. Entries stamped with a batch key are never dropped: their batch
  /// may be in flight or waiting for a retry with the same `Idempotency-Key`, and its body must not change.
  void _trim() {
    while (_entries.length > capacity) {
      final int i = _entries.indexWhere(
        (ClientErrorEntry e) => e.batchKey == null,
      );
      if (i < 0) break;
      _entries.removeAt(i);
    }
  }

  /// Marks the queue dirty; one pending write (after [writeDelay]) saves whatever the queue holds by then.
  void _persist({bool immediately = false}) {
    // before the first load the file's own entries are not known: writing now would erase them
    if (file == null || !_loaded) return;
    _dirty = true;
    if (immediately) {
      _writeNow();
    } else {
      _writeTimer ??= Timer(writeDelay, _writeNow);
    }
  }

  void _writeNow() {
    _writeTimer?.cancel();
    _writeTimer = null;
    final File? f = file;
    if (!_dirty || f == null) return;
    _dirty = false;
    writes++;
    final String body = jsonEncode(<String, Object?>{
      'v': 1,
      'entries': <Object?>[
        for (final ClientErrorEntry e in _entries) e.toJson(),
      ],
    });
    _writing = _writing.then((_) async {
      try {
        await f.parent.create(recursive: true);
        final File tmp = File('${f.path}.tmp');
        await tmp.writeAsString(body, flush: true);
        await tmp.rename(f.path);
      } on Object {
        // never reported, never thrown
      }
    });
  }

  /// Completes when pending writes are done (tests).
  Future<void> settled() {
    _writeNow();
    return _writing;
  }
}
