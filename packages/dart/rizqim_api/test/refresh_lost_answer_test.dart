import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:fake_async/fake_async.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import 'support/fake_backend.dart';

/// The answer to a refresh is lost on the way: the server has spent the token, the app still holds it. The server
/// takes it once more for [grace] (backend `auth.tokens.refresh_grace_seconds`), so the app must give up on the hanging
/// answer early enough for the next attempt to fall inside.
void main() {
  const Duration grace = Duration(seconds: 30);
  const String refreshPath = '/api/v1/auth/refresh';
  final DateTime start = DateTime.utc(2026, 12, 27, 12);

  UserSession first() => UserSession(
    accessToken: 'access-1',
    accessExpiresAt: start.add(const Duration(minutes: 15)),
    refreshToken: 'refresh-1',
    refreshExpiresAt: start.add(const Duration(days: 30)),
    deviceUuid: '22222222-2222-4222-8222-222222222222',
  );

  String? bearer(RequestOptions o) => o.headers['Authorization'] as String?;

  /// Backend `TokenService::refresh` for one device: refresh-1 is spent by the first call, whose answer never comes;
  /// it is taken once more within [grace], later it is `refresh_reused`. A hanging answer ends as on a real
  /// connection, after the request's own `receiveTimeout`.
  Handler server(DateTime Function() now, List<DateTime> refreshes) {
    DateTime? spentAt;
    return (RequestOptions o) async {
      if (o.uri.path != refreshPath) {
        return bearer(o) == 'Bearer access-3'
            ? ok(<String, Object?>{})
            : refuse(401, 'Unauthenticated.');
      }
      refreshes.add(now());
      expect((o.data as Map<Object?, Object?>)['refresh_token'], 'refresh-1');
      final DateTime? spent = spentAt;
      if (spent == null) {
        spentAt = now();
        final Duration limit = o.receiveTimeout!;
        await Future<void>.delayed(limit);
        throw DioException.receiveTimeout(timeout: limit, requestOptions: o);
      }
      return now().difference(spent) > grace
          ? refuse(401, 'Qayta kiring.', reason: AuthReason.refreshReused)
          : ok(
              tokenData(
                access: 'access-3',
                refresh: 'refresh-3',
                accessExpires: now().add(const Duration(minutes: 15)),
              ),
            );
    };
  }

  /// Runs [body] with a client on a clock that [FakeAsync] moves.
  void withClient(
    void Function(
      FakeAsync async,
      RizqimClient client,
      List<DateTime> refreshes,
    )
    body, {
    Duration skew = Duration.zero,
  }) {
    fakeAsync((FakeAsync async) {
      DateTime now() => start.add(async.elapsed);
      final List<DateTime> refreshes = <DateTime>[];
      final RizqimClient client = RizqimClient(
        baseUrl: 'https://api.test/api',
        store: MemoryKeyValueStore(),
        dio: Dio()..httpClientAdapter = FakeAdapter(server(now, refreshes)),
        clock: now,
        refreshSkew: skew,
      );
      unawaited(client.auth.signInUser(first()));
      async.flushMicrotasks();
      body(async, client, refreshes);
      unawaited(client.auth.dispose());
      async.flushMicrotasks();
    });
  }

  test('the next attempt falls inside the grace: the session is kept', () {
    withClient((
      FakeAsync async,
      RizqimClient client,
      List<DateTime> refreshes,
    ) {
      Object? error;
      unawaited(
        client.dio
            .get<Object?>('/v1/orders')
            .then<void>(
              (_) => fail('the refresh got no answer'),
              onError: (Object e) => error = e,
            ),
      );
      async.elapse(const Duration(seconds: 11));
      expect((error as DioException?)?.response?.statusCode, 401);
      expect(client.auth.user?.refreshToken, 'refresh-1');

      // the caller asks again a little later, with the token the server has spent
      async.elapse(const Duration(seconds: 5));
      int? status;
      unawaited(
        client.dio
            .get<Object?>('/v1/orders')
            .then<void>((Response<Object?> r) => status = r.statusCode),
      );
      async.elapse(const Duration(seconds: 1));
      expect(status, 200);
      expect(refreshes, hasLength(2));
      expect(refreshes.last.difference(refreshes.first), lessThan(grace));
      expect(client.auth.user?.refreshToken, 'refresh-3');
    });
  });

  test('a refresh ahead of a request: the same request makes the second attempt itself', () {
    withClient((
      FakeAsync async,
      RizqimClient client,
      List<DateTime> refreshes,
    ) {
      async.elapse(const Duration(minutes: 14, seconds: 45));
      int? status;
      unawaited(
        client.dio
            .get<Object?>('/v1/orders')
            .then<void>((Response<Object?> r) => status = r.statusCode),
      );
      async.elapse(const Duration(seconds: 12));
      expect(status, 200);
      expect(refreshes, hasLength(2));
      expect(client.auth.user?.refreshToken, 'refresh-3');
    }, skew: const Duration(seconds: 30));
  });

  test('only the refresh has the short timeouts', () async {
    final FakeAdapter adapter = FakeAdapter((RequestOptions o) {
      if (o.uri.path == refreshPath) {
        return ok(
          tokenData(
            access: 'access-3',
            refresh: 'refresh-3',
            accessExpires: start.add(const Duration(minutes: 30)),
          ),
        );
      }
      return bearer(o) == 'Bearer access-3'
          ? ok(<String, Object?>{})
          : refuse(401, 'Unauthenticated.');
    });
    final RizqimClient client = RizqimClient(
      baseUrl: 'https://api.test/api',
      store: MemoryKeyValueStore(),
      dio: Dio()..httpClientAdapter = adapter,
      clock: () => start,
    );
    addTearDown(client.auth.dispose);
    await client.auth.signInUser(first());
    await client.dio.get<Object?>('/v1/orders');

    expect(
      <(String, Duration?, Duration?)>[
        for (final RequestOptions r in adapter.requests)
          (r.uri.path, r.connectTimeout, r.receiveTimeout),
      ],
      <(String, Duration?, Duration?)>[
        (
          '/api/v1/orders',
          const Duration(seconds: 10),
          const Duration(seconds: 30),
        ),
        (refreshPath, const Duration(seconds: 8), const Duration(seconds: 10)),
        (
          '/api/v1/orders',
          const Duration(seconds: 10),
          const Duration(seconds: 30),
        ),
      ],
    );
  });

  test(
    'over a real connection: the hanging answer ends after 10 s, not 30',
    () async {
      final HttpServer server = await HttpServer.bind(
        InternetAddress.loopbackIPv4,
        0,
      );
      addTearDown(() => server.close(force: true));
      var calls = 0;
      server.listen((HttpRequest r) async {
        await r.drain<void>();
        if (++calls == 1) return; // spent, and the answer never leaves
        r.response
          ..headers.contentType = ContentType.json
          ..write(
            jsonEncode(<String, Object?>{
              'success': true,
              'data': tokenData(
                access: 'access-3',
                refresh: 'refresh-3',
                accessExpires: start.add(const Duration(minutes: 30)),
              ),
            }),
          );
        await r.response.close();
      });
      final RizqimClient client = RizqimClient(
        baseUrl: 'http://127.0.0.1:${server.port}/api',
        store: MemoryKeyValueStore(),
        clock: () => start,
      );
      addTearDown(client.auth.dispose);
      await client.auth.signInUser(first());

      final Stopwatch watch = Stopwatch()..start();
      await expectLater(
        client.auth.refresh(),
        throwsA(
          isA<ApiException>().having(
            (ApiException e) => e.isNetworkError,
            'network',
            isTrue,
          ),
        ),
      );
      expect(watch.elapsed, lessThan(const Duration(seconds: 20)));
      expect(client.auth.user?.refreshToken, 'refresh-1');
      expect((await client.auth.refresh()).refreshToken, 'refresh-3');
    },
  );
}
