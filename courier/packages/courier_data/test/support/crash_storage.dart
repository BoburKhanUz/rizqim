import 'package:courier_data/testing.dart';

/// How a write ends when it goes wrong.
enum WriteFault {
  /// Nothing reached the disk.
  before,

  /// A part did (a journal line without its end; for a whole-file write the old file stays).
  torn,

  /// Everything did, but the caller hears an error (the `fsync` failed) or the power went right after.
  landed,
}

/// The phone's disk with real file semantics: the journal is text, a torn append leaves half a line that the next
/// append sticks to, a whole-file write leaves the old or the new file. Every write is counted, and any of them can be
/// made to fail once ([failNext]) or to be the last one before the power goes ([powerOffAt]).
class CrashStorage implements SyncStorage {
  String _journal = '';

  /// What is safe from a power loss: a write whose `fsync` failed is in the file for as long as the phone runs, and
  /// gone after that.
  String _durable = '';

  String get journal => _journal;
  set journal(String value) => _journal = _durable = value;

  final Map<String, String> docs = <String, String>{};

  int writes = 0;
  bool _dead = false;

  /// The write with this number (from [writes]) is the last one: it ends as [powerOffAs], then nothing works until
  /// [powerOn].
  int? powerOffAt;
  WriteFault powerOffAs = WriteFault.before;

  /// The next journal writes that fail with the phone still running (a full disk).
  final List<WriteFault> failNext = <WriteFault>[];

  /// The next this many rewrites of the journal fail (appends work).
  int failRewrites = 0;

  /// After this many more rewrites of the journal, every further one fails.
  int? failRewritesAfter;

  /// No room on the disk: nothing can be written, only deleted.
  bool full = false;

  /// While set, writing a document fails (the journal works).
  bool docsFail = false;

  /// While set, reading the journal fails too.
  bool unreadable = false;

  bool get dead => _dead;

  void powerOn() {
    _dead = false;
    powerOffAt = null;
    _journal = _durable;
  }

  WriteFault? _fault({required bool isJournal}) {
    if (_dead) throw const SyncStorageCrash();
    if (full) return WriteFault.before;
    final int n = writes++;
    if (powerOffAt == n) {
      _dead = true;
      return powerOffAs;
    }
    if (isJournal && failNext.isNotEmpty) return failNext.removeAt(0);
    return null;
  }

  List<String> get lines {
    final List<String> all = journal.split('\n');
    if (all.last.isEmpty) all.removeLast();
    return all;
  }

  @override
  Future<List<String>> readLines() async {
    if (_dead || unreadable) throw const SyncStorageCrash();
    return lines;
  }

  @override
  Future<void> appendLine(String line) async {
    final WriteFault? f = _fault(isJournal: true);
    final String text = '$line\n';
    final String written = switch (f) {
      WriteFault.before => '',
      WriteFault.torn => text.substring(0, text.length ~/ 2),
      WriteFault.landed || null => text,
    };
    _journal += written;
    if (f == null || _dead) _durable += written;
    if (f != null) throw const SyncStorageCrash();
  }

  @override
  Future<void> replaceLines(List<String> lines) async {
    if (failRewrites > 0) {
      failRewrites--;
      throw const SyncStorageCrash();
    }
    if (failRewritesAfter case final int left) {
      if (left == 0) throw const SyncStorageCrash();
      failRewritesAfter = left - 1;
    }
    final WriteFault? f = _fault(isJournal: true);
    if (f == null || f == WriteFault.landed) {
      journal = lines.map((String l) => '$l\n').join();
    }
    if (f != null) throw const SyncStorageCrash();
  }

  @override
  Future<String?> readDoc(String key) async {
    if (_dead) throw const SyncStorageCrash();
    return docs[key];
  }

  @override
  Future<void> writeDoc(String key, String content) async {
    final WriteFault? f = docsFail
        ? WriteFault.before
        : _fault(isJournal: false);
    if (f == null || f == WriteFault.landed) docs[key] = content;
    if (f != null) throw const SyncStorageCrash();
  }

  @override
  Future<void> deleteDoc(String key) async {
    // A full disk can still delete
    final WriteFault? f = full && !_dead ? null : _fault(isJournal: false);
    if (f == null || f == WriteFault.landed) docs.remove(key);
    if (f != null) throw const SyncStorageCrash();
  }

  @override
  Future<List<String>> docKeys() async {
    if (_dead) throw const SyncStorageCrash();
    return docs.keys.toList();
  }

  /// Everything on the disk as one text (privacy checks).
  String get everything => '$_journal\n$_durable\n${docs.values.join('\n')}';
}
