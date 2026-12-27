import 'dart:io';
import 'dart:isolate';

// Not the whole package: it is compiled anew for every run
import 'package:courier_data/src/models/enums.dart';
import 'package:courier_data/src/queue/courier_action_queue.dart';
import 'package:pos_sync/pos_sync.dart' show FileSyncStorage;

/// Opens the journal in a folder and never closes it: as another process (`dart hold_journal.dart <folder>`) or as
/// another engine of the same one (`Isolate.spawnUri`).
Future<void> main(List<String> args, [SendPort? port]) async {
  final CourierActionQueue q = await CourierActionQueue.open(
    FileSyncStorage(Directory(args.single)),
  );
  await q.enqueue(
    owner: const CourierOwner(storeId: 7, courierId: 41),
    type: CourierOpType.pickedUp,
    deliveryUuid: 'held',
    payload: <String, Object?>{},
    offline: true,
  );
  port?.send('held');
  stdout.writeln('held');
  await Future<void>.delayed(const Duration(minutes: 5));
  await q.close();
}
