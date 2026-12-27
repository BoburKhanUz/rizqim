import 'dart:async';

import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import 'support/fake_backend.dart';

/// Answers that arrive after the person (or the terminal) on the device has changed: they belong to a session that is
/// over and must not touch the one that is there now, in memory, on disk or on the wire.
void main() {
  const String refreshPath = '/api/v1/auth/refresh';
  const String logoutPath = '/api/v1/auth/logout';
  const String sessionChanged = 'session_changed';

  late DateTime now;
  late _GatedStore store;
  late FakeAdapter adapter;
  late RizqimClient client;
  late List<AuthEvent> events;

  RizqimClient build({Duration skew = Duration.zero}) => RizqimClient(
    baseUrl: 'https://api.test/api',
    store: store,
    dio: Dio()..httpClientAdapter = adapter,
    clock: () => now,
    refreshSkew: skew,
  );

  setUp(() {
    now = DateTime.utc(2026, 12, 27, 12);
    store = _GatedStore();
    adapter = FakeAdapter(
      (RequestOptions o) => refuse(404, 'unhandled ${o.method} ${o.uri.path}'),
    );
    client = build();
    events = <AuthEvent>[];
    client.auth.events.listen(events.add);
  });

  tearDown(() => client.auth.dispose());

  /// The session of [who]: tokens `<who>-access-1` and `<who>-refresh-1`.
  UserSession session(
    String who, {
    Duration ttl = const Duration(minutes: 15),
  }) => UserSession(
    accessToken: '$who-access-1',
    accessExpiresAt: now.add(ttl),
    refreshToken: '$who-refresh-1',
    refreshExpiresAt: now.add(const Duration(days: 30)),
    deviceUuid: '22222222-2222-4222-8222-222222222222',
  );

  ResponseBody renewed(String who) => ok(
    tokenData(
      access: '$who-access-2',
      refresh: '$who-refresh-2',
      accessExpires: now.add(const Duration(minutes: 15)),
    ),
  );

  String? bearer(RequestOptions o) => o.headers['Authorization'] as String?;

  Iterable<String?> sentTo(String path) => adapter.requests
      .where((RequestOptions r) => r.uri.path == path)
      .map(bearer);

  Future<UserSession?> onDisk() async =>
      (await CredentialStorage(store).read()).user;

  Future<void> until(bool Function() done) async {
    for (var i = 0; i < 1000 && !done(); i++) {
      await Future<void>.delayed(const Duration(milliseconds: 2));
    }
    expect(done(), isTrue, reason: 'the awaited step never came');
  }

  Future<void> settle() =>
      Future<void>.delayed(const Duration(milliseconds: 30));

  /// The error [call] ends with, as the apps read it.
  Future<ApiException?> failure(Future<Object?> call) =>
      call.then((_) => null, onError: (Object e) => ApiException.from(e));

  /// The three ways A's refresh can end.
  final Map<String, ResponseBody Function(RequestOptions)> endings =
      <String, ResponseBody Function(RequestOptions)>{
        'success': (_) => renewed('A'),
        'a dead refresh token': (_) =>
            refuse(401, 'Qayta kiring.', reason: AuthReason.refreshReused),
        'a network error': (RequestOptions o) =>
            throw DioException.connectionError(
              requestOptions: o,
              reason: 'offline',
            ),
      };

  /// A's access token is dead, A's refresh waits for [gate] and ends with [ending]; everybody else is served.
  void serve(
    Completer<void> gate,
    ResponseBody Function(RequestOptions) ending,
  ) {
    adapter.handler = (RequestOptions o) async {
      if (o.uri.path == refreshPath) {
        await gate.future;
        return ending(o);
      }
      if (o.uri.path == logoutPath) return ok(null);
      return bearer(o) == 'Bearer A-access-1'
          ? refuse(401, 'Unauthenticated.')
          : ok(<String, Object?>{});
    };
  }

  group("A's refresh answers after B signed in", () {
    for (final MapEntry<String, ResponseBody Function(RequestOptions)> ending
        in endings.entries) {
      test(
        '${ending.key}: B stays, A gets a clear error and nothing of A goes out as B',
        () async {
          final Completer<void> gate = Completer<void>();
          serve(gate, ending.value);
          await client.auth.signInUser(session('A'));
          final Future<ApiException?> first = failure(
            client.dio.post<Object?>('/v1/orders'),
          );
          final Future<ApiException?> second = failure(
            client.dio.post<Object?>('/v1/addresses'),
          );
          await until(() => adapter.count(refreshPath) == 1);
          await settle(); // both 401s wait for the one refresh
          final Future<ApiException?> direct = failure(client.auth.refresh());

          await client.auth.signOutUser();
          await client.auth.signInUser(session('B'));
          await settle(); // B's own sign-in event has been delivered
          events.clear();
          gate.complete();

          for (final Future<ApiException?> waiting in <Future<ApiException?>>[
            first,
            second,
            direct,
          ]) {
            final ApiException? e = await waiting;
            expect(e?.reason, sessionChanged);
            expect(e?.isNetworkError, isFalse);
          }
          await settle();
          expect(client.auth.user?.accessToken, 'B-access-1');
          expect(client.auth.user?.refreshToken, 'B-refresh-1');
          expect((await onDisk())?.refreshToken, 'B-refresh-1');
          expect(events, isEmpty);
          expect(adapter.count(refreshPath), 1);
          expect(sentTo('/api/v1/orders'), <String>['Bearer A-access-1']);
          expect(sentTo('/api/v1/addresses'), <String>['Bearer A-access-1']);

          await client.dio.get<Object?>('/v1/me');
          expect(sentTo('/api/v1/me'), <String>['Bearer B-access-1']);
        },
      );
    }

    test('B replacing A without a sign-out is another session too', () async {
      final Completer<void> gate = Completer<void>();
      serve(gate, endings['success']!);
      await client.auth.signInUser(session('A'));
      final Future<ApiException?> waiting = failure(client.auth.refresh());
      await until(() => adapter.count(refreshPath) == 1);
      await client.auth.signInUser(session('B'));
      gate.complete();
      expect((await waiting)?.reason, sessionChanged);
      expect(client.auth.user?.accessToken, 'B-access-1');
    });

    test(
      "B's own refresh does not wait for A's and stays the only one of B",
      () async {
        final Completer<void> gateA = Completer<void>();
        final Completer<void> gateB = Completer<void>();
        adapter.handler = (RequestOptions o) async {
          if (o.uri.path != refreshPath) return ok(null);
          final bool ofA =
              (o.data as Map<Object?, Object?>)['refresh_token'] ==
              'A-refresh-1';
          await (ofA ? gateA : gateB).future;
          return renewed(ofA ? 'A' : 'B');
        };
        await client.auth.signInUser(session('A'));
        final Future<ApiException?> ofA = failure(client.auth.refresh());
        await until(() => adapter.count(refreshPath) == 1);
        await client.auth.signInUser(session('B'));

        final Future<UserSession> ofB = client.auth.refresh();
        await until(() => adapter.count(refreshPath) == 2);
        gateA.complete();
        expect((await ofA)?.reason, sessionChanged);
        // A's end does not open the way for a second refresh of B: the server would call it a stolen token
        final Future<UserSession> again = client.auth.refresh();
        gateB.complete();
        expect((await ofB).accessToken, 'B-access-2');
        expect((await again).accessToken, 'B-access-2');
        expect(adapter.count(refreshPath), 2);
        expect((await onDisk())?.refreshToken, 'B-refresh-2');
      },
    );
  });

  group('sign-out during a refresh, nobody signs in', () {
    for (final MapEntry<String, ResponseBody Function(RequestOptions)> ending
        in endings.entries) {
      test('${ending.key}: nobody is brought back', () async {
        final Completer<void> gate = Completer<void>();
        serve(gate, ending.value);
        await client.auth.signInUser(session('A'));
        final Future<ApiException?> request = failure(
          client.dio.get<Object?>('/v1/orders'),
        );
        await until(() => adapter.count(refreshPath) == 1);
        await client.auth.signOutUser();
        gate.complete();

        expect((await request)?.reason, sessionChanged);
        await settle();
        expect(client.auth.user, isNull);
        expect(store.values, isEmpty);
        expect(adapter.count('/api/v1/orders'), 1);
        expect(events.map((AuthEvent e) => e.kind), <AuthEventKind>[
          AuthEventKind.userSignedIn,
          AuthEventKind.userSignedOut,
        ]);
        expect(events.last.reason, 'logout');
      });
    }
  });

  group('requests of A that meet B', () {
    test(
      "a late 401 of A's request is not repeated and does not touch B",
      () async {
        final Completer<void> gate = Completer<void>();
        adapter.handler = (RequestOptions o) async {
          if (o.uri.path == '/api/v1/orders') {
            await gate.future;
            return refuse(401, 'Unauthenticated.');
          }
          return ok(null);
        };
        await client.auth.signInUser(session('A'));
        final Future<ApiException?> request = failure(
          client.dio.post<Object?>('/v1/orders'),
        );
        await until(() => adapter.count('/api/v1/orders') == 1);
        await client.auth.signOutUser();
        await client.auth.signInUser(session('B'));
        gate.complete();

        expect((await request)?.reason, sessionChanged);
        expect(adapter.count('/api/v1/orders'), 1);
        expect(adapter.count(refreshPath), 0);
        expect(client.auth.user?.accessToken, 'B-access-1');
      },
    );

    test('the refresh ahead of a request (token about to expire): the request never leaves', () async {
      await client.auth.dispose();
      client = build(skew: const Duration(seconds: 30));
      final Completer<void> gate = Completer<void>();
      serve(gate, endings['success']!);
      await client.auth.signInUser(
        session('A', ttl: const Duration(seconds: 10)),
      );
      final Future<ApiException?> request = failure(
        client.dio.post<Object?>('/v1/orders'),
      );
      await until(() => adapter.count(refreshPath) == 1);
      await client.auth.signInUser(session('B'));
      gate.complete();

      expect((await request)?.reason, sessionChanged);
      expect(adapter.count('/api/v1/orders'), 0);
      expect(client.auth.user?.accessToken, 'B-access-1');
    });

    test('B signs in between the refresh and the repeated request', () async {
      final Completer<void> gate = Completer<void>()..complete();
      serve(gate, endings['success']!);
      await client.auth.signInUser(session('A'));
      client.auth.events.listen((AuthEvent e) {
        if (e.kind == AuthEventKind.tokensRefreshed) {
          unawaited(client.auth.signInUser(session('B')));
        }
      });
      expect(
        (await failure(client.dio.post<Object?>('/v1/orders')))?.reason,
        sessionChanged,
      );
      expect(sentTo('/api/v1/orders'), <String>['Bearer A-access-1']);
      expect(client.auth.user?.accessToken, 'B-access-1');
    });

    test(
      "a slow sign-out of A does not sign B out, and is never sent as B's",
      () async {
        final Completer<void> gate = Completer<void>();
        adapter.handler = (RequestOptions o) async {
          if (o.uri.path == logoutPath) await gate.future;
          return ok(null);
        };
        await client.auth.signInUser(session('A'));
        final Future<void> out = client.auth.signOutUser();
        await until(() => adapter.count(logoutPath) == 1);
        await client.auth.signInUser(session('B'));
        gate.complete();
        await out;
        expect(client.auth.user?.accessToken, 'B-access-1');
        expect((await onDisk())?.accessToken, 'B-access-1');

        // B's sign-out called, C there before the request has left
        final Future<void> outB = client.auth.signOutUser();
        await client.auth.signInUser(session('C'));
        await outB;
        expect(client.auth.user?.accessToken, 'C-access-1');
        expect(sentTo(logoutPath), isNot(contains('Bearer C-access-1')));
      },
    );
  });

  group('the copy on disk', () {
    test(
      "A's new pair is still being written when B signs in: B's is the last",
      () async {
        final Completer<void> gate = Completer<void>()..complete();
        serve(gate, endings['success']!);
        await client.auth.signInUser(session('A'));
        store.hold = Completer<void>();
        final Future<ApiException?> waiting = failure(client.auth.refresh());
        await until(() => store.waiting == 1);
        final Future<void> signIn = client.auth.signInUser(session('B'));
        store.hold!.complete();
        await signIn;

        expect((await waiting)?.reason, sessionChanged);
        expect(client.auth.user?.accessToken, 'B-access-1');
        expect((await onDisk())?.accessToken, 'B-access-1');
        await settle();
        expect(
          events.map((AuthEvent e) => e.kind),
          isNot(contains(AuthEventKind.tokensRefreshed)),
        );
      },
    );

    test('A is being deleted when B signs in: B is the last', () async {
      final Completer<void> gate = Completer<void>()..complete();
      serve(gate, endings['a dead refresh token']!);
      await client.auth.signInUser(session('A'));
      store.hold = Completer<void>();
      final Future<ApiException?> waiting = failure(client.auth.refresh());
      await until(() => store.waiting == 1);
      final Future<void> signIn = client.auth.signInUser(session('B'));
      store.hold!.complete();
      await signIn;

      expect((await waiting)?.reason, sessionChanged);
      expect((await onDisk())?.accessToken, 'B-access-1');
    });

    test('a restore overtaken by a sign-in keeps the sign-in', () async {
      await client.auth.signInUser(session('A'));
      await client.auth.dispose();
      client = build();
      store.holdReads = Completer<void>();
      final Future<void> restored = client.auth.restore();
      await client.auth.signInUser(session('B'));
      store.holdReads!.complete();
      await restored;
      expect(client.auth.user?.accessToken, 'B-access-1');
    });

    test(
      'a restore while a sign-out is still being written brings nobody back',
      () async {
        adapter.handler = (RequestOptions o) => ok(null);
        await client.auth.signInUser(session('A'));
        store.hold = Completer<void>();
        final Future<void> out = client.auth.signOutUser();
        await until(() => store.waiting == 1);
        final Future<void> restored = client.auth.restore();
        await settle();
        store.hold!.complete();
        await out;
        await restored;
        expect(client.auth.user, isNull);
      },
    );

    test(
      'a restore of the same session does not lose the refresh under way',
      () async {
        final Completer<void> gate = Completer<void>();
        serve(gate, endings['success']!);
        await client.auth.signInUser(session('A'));
        final Future<UserSession> refreshed = client.auth.refresh();
        await until(() => adapter.count(refreshPath) == 1);
        await client.auth.restore();
        gate.complete();
        expect((await refreshed).accessToken, 'A-access-2');
        expect((await onDisk())?.refreshToken, 'A-refresh-2');
      },
    );
  });

  group('the till: device and PIN sessions', () {
    const String staffPath =
        '/api/v1/devices/11111111-1111-4111-8111-111111111111/staff-session';

    ResponseBody staff(int id) => ok(<String, Object?>{
      ...staffData(
        token: 'staff-$id',
        expiresAt: now.add(const Duration(hours: 12)),
      ),
      'user': <String, Object?>{
        'id': id,
        'name': 'Xodim $id',
        'role': 'cashier',
        'branch_id': 3,
      },
    });

    late Map<int, Completer<void>> pinGates;
    late Completer<void>? unpairGate;
    late int pairings;

    setUp(() async {
      pinGates = <int, Completer<void>>{};
      unpairGate = null;
      pairings = 0;
      adapter.handler = (RequestOptions o) async {
        switch ((o.method, o.uri.path)) {
          case ('POST', '/api/v1/devices/pair'):
            return ok(pairData(token: 'terminal-${++pairings}'), status: 201);
          case ('POST', staffPath):
            final int id = (o.data as Map<Object?, Object?>)['user_id']! as int;
            await pinGates[id]?.future;
            return staff(id);
          case ('DELETE', '/api/v1/terminal'):
            await unpairGate?.future;
            return ok(null);
          case ('POST', '/api/v1/terminal/sync-key'):
            return ok(<String, Object?>{'key': 'a2V5', 'kid': 2});
          default:
            return ok(null);
        }
      };
      await client.auth.pairTerminal('ABCD-EFGH');
      client.auth.rememberStaffForResume = true;
      events.clear();
    });

    test(
      'an older PIN login that answers late does not replace the newer one',
      () async {
        pinGates[5] = Completer<void>();
        final Future<ApiException?> late5 = failure(
          client.auth.signInStaff(userId: 5, pin: '1111'),
        );
        await until(() => adapter.count(staffPath) == 1);
        await client.auth.signInStaff(userId: 6, pin: '2222');
        pinGates[5]!.complete();

        expect((await late5)?.reason, sessionChanged);
        expect(client.auth.staff?.userId, 6);
        expect(client.auth.currentToken, 'staff-6');
        expect(client.auth.staffSignedInAt, now);
        await client.auth.resumeWritten;
        expect(
          StaffResumeRecord.tryParse(store.values[AuthSession.staffResumeKey]!)
              ?.userId,
          6,
        );
      },
    );

    test(
      'a newer PIN login still replaces an older one that answered first',
      () async {
        pinGates[6] = Completer<void>();
        final Future<StaffSession> newer = Future<StaffSession>(
          () => client.auth.signInStaff(userId: 6, pin: '2222'),
        );
        final StaffSession older = await client.auth.signInStaff(
          userId: 5,
          pin: '1111',
        );
        expect(older.userId, 5);
        pinGates[6]!.complete();
        expect((await newer).userId, 6);
        expect(client.auth.staff?.userId, 6);
      },
    );

    test('a PIN login that answers after the terminal is gone or another one signs nobody in', () async {
      pinGates[5] = Completer<void>();
      final Future<ApiException?> gone = failure(
        client.auth.signInStaff(userId: 5, pin: '1111'),
      );
      await until(() => adapter.count(staffPath) == 1);
      await client.auth.forgetTerminal();
      pinGates[5]!.complete();
      expect((await gone)?.reason, sessionChanged);
      expect(client.auth.staff, isNull);

      await client.auth.pairTerminal('ABCD-EFGH');
      pinGates[5] = Completer<void>();
      final Future<ApiException?> other = failure(
        client.auth.signInStaff(userId: 5, pin: '1111'),
      );
      await until(() => adapter.count(staffPath) == 2);
      await client.auth.pairTerminal('ABCD-EFGH');
      pinGates[5]!.complete();
      expect((await other)?.reason, sessionChanged);
      expect(client.auth.staff, isNull);
      expect(client.auth.terminalToken, 'terminal-3');
      await client.auth.resumeWritten;
      expect(store.values.containsKey(AuthSession.staffResumeKey), isFalse);
    });

    test('a new sync key during a PIN login is the same terminal', () async {
      pinGates[5] = Completer<void>();
      final Future<StaffSession> login = client.auth.signInStaff(
        userId: 5,
        pin: '1111',
      );
      await until(() => adapter.count(staffPath) == 1);
      expect((await client.auth.renewSyncKey())?.kid, 2);
      pinGates[5]!.complete();
      expect((await login).userId, 5);
      expect(client.auth.staff?.userId, 5);
    });

    test(
      'an unpairing that answers after another pairing leaves the new terminal',
      () async {
        unpairGate = Completer<void>();
        final Future<bool> unpaired = client.auth.unpairTerminal();
        await until(() => adapter.count('/api/v1/terminal') == 1);
        await client.auth.pairTerminal('ABCD-EFGH');
        unpairGate!.complete();
        expect(await unpaired, isTrue);
        expect(client.auth.terminalToken, 'terminal-2');
        expect(
          (await CredentialStorage(store).read()).terminal?.token,
          'terminal-2',
        );
      },
    );

    test('late 401s of the staff member and the terminal before leave the present ones', () async {
      await client.auth.signInStaff(userId: 5, pin: '1111');
      await client.auth.signInStaff(userId: 6, pin: '2222');
      client.auth.handleStaffRejected('staff-5');
      expect(client.auth.staff?.userId, 6);
      await client.auth.pairTerminal('ABCD-EFGH');
      await client.auth.handleTerminalRejected('terminal-1');
      expect(client.auth.terminalToken, 'terminal-2');
    });

    test('a personal request repeated after a refresh never goes out as the staff member who signed in '
        'meanwhile', () async {
      final Handler till = adapter.handler;
      final Completer<void> gate = Completer<void>();
      adapter.handler = (RequestOptions o) async {
        if (o.uri.path == refreshPath) {
          await gate.future;
          return renewed('A');
        }
        if (bearer(o) == 'Bearer A-access-1') {
          return refuse(401, 'Unauthenticated.');
        }
        return till(o);
      };
      await client.auth.signInUser(session('A'));
      final Future<Response<Object?>> request = client.dio.post<Object?>(
        '/v1/orders',
      );
      await until(() => adapter.count(refreshPath) == 1);
      await client.auth.signInStaff(userId: 5, pin: '1111');
      gate.complete();
      await request;
      expect(sentTo('/api/v1/orders'), <String>[
        'Bearer A-access-1',
        'Bearer A-access-2',
      ]);
    });
  });
}

/// A store whose writes (and deletes) wait for [hold] and whose reads wait for [holdReads].
class _GatedStore extends MemoryKeyValueStore {
  Completer<void>? hold;
  Completer<void>? holdReads;

  /// Writes and deletes that have begun while [hold] was set.
  int waiting = 0;

  Future<void> _gate() async {
    final Completer<void>? h = hold;
    if (h == null) return;
    waiting++;
    await h.future;
  }

  @override
  Future<String?> read(String key) async {
    final String? value = values[key]; // what was there when the read began
    await holdReads?.future;
    return value;
  }

  @override
  Future<void> write(String key, String value) async {
    await _gate();
    await super.write(key, value);
  }

  @override
  Future<void> delete(String key) async {
    await _gate();
    await super.delete(key);
  }
}
