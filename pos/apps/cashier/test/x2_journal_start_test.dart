import 'dart:io';
import 'dart:ui';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_sync/pos_sync.dart';
import 'package:rizqim_cashier/src/app.dart';
import 'package:rizqim_cashier/src/services.dart';
import 'package:rizqim_cashier/src/storage/journal_start.dart';

import 'support/harness.dart';

/// A journal that cannot be read at all (an I/O error, a folder the app may not open).
class _DeadDisk extends MemorySyncStorage {
  int writes = 0;

  @override
  Future<List<String>> readLines() async =>
      throw const FileSystemException('Input/output error');

  @override
  Future<void> appendLine(String line) async => writes++;

  @override
  Future<void> replaceLines(List<String> next) async => writes++;

  @override
  Future<void> writeDoc(String key, String content) async => writes++;

  @override
  Future<void> deleteDoc(String key) async => writes++;
}

/// Audit F3: any failure opening the journal at start used to leave a blank window.
void main() {
  test('a journal that cannot be opened: no store, the error is reported, nothing is written', () async {
    final _DeadDisk disk = _DeadDisk()..lines.add('kept');
    final List<Object> reported = <Object>[];
    final JournalStart start = await openJournal(
      () async => disk,
      report: (Object e, StackTrace _) => reported.add(e),
    );
    expect(start.store, isNull);
    expect(start.failed, isTrue);
    expect(reported.single, isA<FileSystemException>());
    expect(disk.writes, 0);
    expect(disk.lines, <String>['kept']);

    // A journal that opens: the store
    final JournalStart ok = await openJournal(() async => MemorySyncStorage());
    expect(ok.failed, isFalse);
    expect(ok.store, isNotNull);
  });

  testWidgets(
    'the till starts without the offline mode and says so on every screen',
    (WidgetTester tester) async {
      final CashierHarness h = CashierHarness();
      setScreen(tester, const Size(1280, 800));
      await tester.pumpWidget(
        CashierApp(
          services: CashierServices(
            client: h.client,
            settings: h.settings,
            journalFailed: true,
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('Kassani ulash'), findsOneWidget);
      expect(
        find.textContaining("Disk to'lgan yoki jurnal o'qilmayapti"),
        findsOneWidget,
      );
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('a journal that opened: no notice', (WidgetTester tester) async {
    final CashierHarness h = CashierHarness();
    await pumpCashier(tester, h);
    expect(find.textContaining("jurnal o'qilmayapti"), findsNothing);
  });
}
