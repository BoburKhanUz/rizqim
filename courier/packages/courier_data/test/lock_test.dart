import 'dart:convert';
import 'dart:io';
import 'dart:isolate';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:test/test.dart';

const CourierOwner sardor = CourierOwner(storeId: 7, courierId: 41);

void main() {
  late Directory dir;
  setUp(() => dir = Directory.systemTemp.createTempSync('courier_lock'));
  tearDown(() => dir.deleteSync(recursive: true));

  Future<CourierActionQueue> open([Directory? at]) =>
      CourierActionQueue.open(FileSyncStorage(at ?? dir));
  Future<QueuedAction> add(CourierActionQueue q, String delivery) => q.enqueue(
    owner: sardor,
    type: CourierOpType.pickedUp,
    deliveryUuid: delivery,
    payload: <String, Object?>{},
    offline: true,
  );
  File journal() => File('${dir.path}/journal.log');
  List<String> waiting(CourierActionQueue q) => <String>[
    for (final QueuedAction a in q.pendingAll) a.deliveryUuid,
  ];

  test('a second opener is refused and changes nothing; the first one goes on '
      '(m3)', () async {
    final CourierActionQueue q = await open();
    await add(q, 'a');
    final String before = journal().readAsStringSync();
    final Link other = Link('${dir.path}_link')..createSync(dir.path);
    addTearDown(other.deleteSync);
    for (final Directory way in <Directory>[dir, Directory(other.path)]) {
      await expectLater(open(way), throwsA(isA<JournalInUseException>()));
    }
    expect(journal().readAsStringSync(), before);
    await add(q, 'b');
    await q.close();
    final CourierActionQueue next = await open();
    expect(waiting(next), <String>['a', 'b']);
    await next.close();
  });

  test('another folder is another journal', () async {
    final Directory two = Directory.systemTemp.createTempSync('courier_lock');
    addTearDown(() => two.deleteSync(recursive: true));
    final CourierActionQueue a = await open();
    final CourierActionQueue b = await open(two);
    await a.close();
    await b.close();
  });

  test('a journal that could not be read is not held', () async {
    // A file that is there and cannot be read, also not by root
    final Link broken = Link('${dir.path}/journal.log')
      ..createSync('/proc/self/mem');
    await expectLater(open(), throwsA(isA<FileSystemException>()));
    broken.deleteSync();
    await (await open()).close();
  });

  Future<Uri> holder() async => (await Isolate.resolvePackageUri(
    Uri.parse('package:courier_data/courier_data.dart'),
  ))!.resolve('../test/support/hold_journal.dart');

  test(
    'held by another engine of the app; free once that is shut down',
    () async {
      final ReceivePort held = ReceivePort();
      final ReceivePort gone = ReceivePort();
      final Isolate engine = await Isolate.spawnUri(
        await holder(),
        <String>[dir.path],
        held.sendPort,
        onExit: gone.sendPort,
      );
      await held.first;
      await expectLater(open(), throwsA(isA<JournalInUseException>()));
      engine.kill(priority: Isolate.immediate);
      await gone.first;
      // The system takes the name back when the engine's memory goes: shortly after its end
      for (var i = 0; ; i++) {
        try {
          final CourierActionQueue q = await open();
          expect(waiting(q), <String>['held']);
          await q.close();
          break;
        } on JournalInUseException {
          if (i == 100) rethrow;
          await Future<void>.delayed(const Duration(milliseconds: 20));
        }
      }
    },
  );

  test('held by another process; a killed one does not block', () async {
    final Process p = await Process.start(Platform.resolvedExecutable, <String>[
      '--packages=${(await Isolate.packageConfig)!.toFilePath()}',
      (await holder()).toFilePath(),
      dir.path,
    ]);
    final Future<String> errors = p.stderr.transform(utf8.decoder).join();
    final String said = await p.stdout
        .transform(utf8.decoder)
        .firstWhere((String s) => s.contains('held'), orElse: () => '');
    if (said.isEmpty) fail(await errors);
    await expectLater(open(), throwsA(isA<JournalInUseException>()));
    p.kill(ProcessSignal.sigkill);
    await p.exitCode;
    final CourierActionQueue q = await open();
    expect(waiting(q), <String>['held']);
    await q.close();
  });
}
