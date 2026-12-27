import 'dart:io';
import 'dart:math';

import 'package:pos_sync/pos_sync.dart';
import 'package:test/test.dart';

/// A disk with no room left: rewriting the journal (the cut of a torn tail, a compaction) fails; appends work again
/// once [full] is cleared.
class _FullDisk extends MemorySyncStorage {
  bool full = false;

  @override
  Future<void> replaceLines(List<String> next) async {
    if (full) throw const FileSystemException('No space left on device');
    await super.replaceLines(next);
  }

  @override
  Future<void> writeDoc(String key, String content) async {
    if (full) throw const FileSystemException('No space left on device');
    await super.writeDoc(key, content);
  }
}

/// Audit F3: a torn last line (a power cut) found at start while the journal cannot be rewritten (disk full). The
/// store used to fail to open, and the till showed a blank window.
void main() {
  final DateTime now = DateTime.utc(2026, 12, 26, 9);
  Future<SyncStore> openStore(SyncStorage storage) =>
      SyncStore.open(storage, clock: () => now, random: Random(5));

  Future<SyncOperation> put(SyncStore store, String type) =>
      store.enqueue(type, <String, Object?>{'order': 'o-1'}, staffId: 3);

  for (final int keep in <int>[40, 3]) {
    test(
      'the store opens with every operation; the torn bytes ($keep of them) are fenced off before the next '
      'line and nothing is lost',
      () async {
        final _FullDisk disk = _FullDisk();
        final SyncStore store = await openStore(disk);
        final SyncOperation a = await put(store, SyncOpType.orderOpen);
        final SyncOperation b = await put(store, SyncOpType.billPay);
        // The power goes in the middle of a third line
        disk.tearNextAppend = true;
        await expectLater(
          put(store, SyncOpType.orderClose),
          throwsA(isA<SyncStorageCrash>()),
        );
        disk.tornTail = disk.tornTail!.substring(0, keep);

        disk.full = true;
        final SyncStore reopened = await openStore(disk);
        expect(reopened.pending.map((SyncOperation o) => o.opId), <String>[
          a.opId,
          b.opId,
        ]);
        // Nothing was cut
        expect(disk.tornTail, isNotNull);
        expect(disk.lines, hasLength(2));

        // Room again: the next operation lands on its own line
        disk.full = false;
        final SyncOperation c = await put(reopened, SyncOpType.orderClose);
        final SyncStore again = await openStore(disk);
        expect(again.pending.map((SyncOperation o) => o.opId), <String>[
          a.opId,
          b.opId,
          c.opId,
        ]);
        expect(again.pending.map((SyncOperation o) => o.seq), <int>[1, 2, 3]);
        // A long enough fragment is named by a `void` record: not damage. A shorter one is reported, never read
        expect(again.damaged, keep >= 8 ? isEmpty : hasLength(1));
      },
    );
  }
}
