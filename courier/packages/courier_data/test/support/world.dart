import 'dart:async';
import 'dart:math';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:rizqim_api/rizqim_api.dart'
    show MemoryKeyValueStore, RizqimClient;
import 'package:test/test.dart';

import 'crash_storage.dart';

const int sardor = 41;
const int botir = 42;

/// One phone, the fake server and the courier app's data layer between them. No timers unless asked for: a test moves
/// the time ([pass]) and drives the reads and the sending itself.
class World {
  World({
    this.phoneError = Duration.zero,
    this.timers = false,
    int seed = 1,
    bool shift = true,
  }) : random = Random(seed) {
    server.addCourier();
    server.addCourier(id: botir);
    if (shift) openShift(sardor);
  }

  /// How far the phone's clock is from the server's.
  Duration phoneError;
  final bool timers;

  /// One for all processes of the phone: two of them never make the same UUID.
  final Random random;

  final FakeCourierServer server = FakeCourierServer();
  final CrashStorage disk = CrashStorage();
  MemoryKeyValueStore secure = MemoryKeyValueStore();
  late RizqimClient client;
  late CourierStore store;
  late FakeCourierLive live;
  bool withLive = false;
  final List<CourierProblem> problems = <CourierProblem>[];
  final List<Duration> waits = <Duration>[];
  String device = '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1a01';

  DateTime phoneNow() => server.now.add(phoneError);
  void pass(Duration d) => server.advance(d);

  void openShift(int courier, {String? onDevice}) {
    final FakeCourierAccount c = server.couriers[courier]!;
    c.shift = server.newShift();
    c.shiftDevice = onDevice ?? device;
  }

  /// The app process starts: a new client and store on the same phone.
  Future<CourierStore> boot() async {
    client = server.client(store: secure, clock: phoneNow);
    await client.auth.restore();
    live = server.live();
    return store = await CourierStore.open(
      api: CourierApi(client),
      storage: disk,
      deviceUuid: () => device,
      live: withLive ? live : const NoCourierLive(),
      clock: phoneNow,
      random: random,
      timers: timers,
      wait: (Duration d) async => waits.add(d),
      onProblem: problems.add,
    );
  }

  Future<CourierStore> signIn([int courier = sardor]) async {
    await client.auth.signInUser(server.session(courier, deviceUuid: device));
    await store.signIn();
    await idle();
    return store;
  }

  /// [boot] and [signIn].
  Future<CourierStore> start([int courier = sardor]) async {
    await boot();
    return signIn(courier);
  }

  Future<void> signOut() async {
    await store.signOut();
    await client.auth.signOutUser();
  }

  /// The process is killed and started again (no sign-out).
  Future<CourierStore> restart() async {
    await store.dispose();
    await boot();
    if (client.auth.user != null && await store.restore()) await idle();
    return store;
  }

  /// Until nothing is under way (reads, sending, documents).
  Future<void> idle() async {
    for (var quiet = 0; quiet < 3;) {
      await Future<void>.delayed(Duration.zero);
      quiet = store.refresher.running || store.sending ? 0 : quiet + 1;
    }
  }

  /// Until [done] (a request under way has got somewhere).
  Future<void> until(bool Function() done) async {
    for (var i = 0; i < 100 && !done(); i++) {
      await Future<void>.delayed(Duration.zero);
    }
    expect(done(), isTrue);
  }

  List<RequestOptions> requests(
    String path, {
    String? method,
  }) => <RequestOptions>[
    for (final RequestOptions o in server.requests)
      if (o.uri.path.endsWith(path) && (method == null || o.method == method))
        o,
  ];

  /// The bodies of the sync requests.
  List<Json> get batches => <Json>[
    for (final RequestOptions o in requests('/courier/sync')) o.data! as Json,
  ];

  List<String> opIdsOf(Json batch) => <String>[
    for (final Object? op in batch['ops']! as List<Object?>)
      (op! as Json)['op_id']! as String,
  ];

  Future<void> close() => store.dispose();
}

/// What a [CourierApiException] with this reason matches.
Matcher refusal(RefusalReason reason) => throwsA(
  isA<CourierApiException>().having(
    (CourierApiException e) => e.reason,
    'reason',
    reason,
  ),
);

Matcher failure(ApiFailure kind) => throwsA(
  isA<CourierApiException>().having(
    (CourierApiException e) => e.failure,
    'failure',
    kind,
  ),
);
