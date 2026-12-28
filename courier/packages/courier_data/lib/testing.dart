/// Test support of the courier data layer: the fake server built on the contract fixtures and its live channel.
/// For tests only (it reads `packages/api-spec/fixtures/courier` from the repository).
library;

export 'package:pos_sync/pos_sync.dart'
    show FileSyncStorage, MemorySyncStorage, SyncStorage, SyncStorageCrash;

export 'src/queue/journal_codec.dart' show decodeLine, encodeLine;
export 'src/testing/courier_fixtures.dart';
export 'src/testing/fake_cash.dart';
export 'src/testing/fake_courier_live.dart';
export 'src/testing/fake_courier_server.dart';
