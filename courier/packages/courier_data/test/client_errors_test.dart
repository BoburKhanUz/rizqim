import 'dart:convert';
import 'dart:io';

import 'package:fake_async/fake_async.dart';
import 'package:courier_data/courier_data.dart';
import 'package:rizqim_api/rizqim_api.dart' show ApiException;
import 'package:test/test.dart';

ClientErrorReporter make({
  ClientErrorQueue? queue,
  ClientErrorTransport? transport,
  DateTime Function()? clock,
  bool Function()? canSend,
  int capacity = 50,
}) {
  return ClientErrorReporter(
    app: CourierErrorApp.courier,
    release: '1.0.0+1',
    platform: 'android',
    queue: queue ?? ClientErrorQueue(capacity: capacity),
    transport: transport,
    canSend: canSend ?? () => true,
    clock: clock,
  );
}

void main() {
  group('queue', () {
    test('keeps at most capacity entries, oldest dropped', () {
      final ClientErrorReporter r = make(capacity: 5);
      for (var i = 0; i < 9; i++) {
        r.report(StateError('boom ${String.fromCharCode(97 + i)}'), null);
      }
      expect(r.queue.length, 5);
      expect(r.queue.entries.first.message, contains('boom e'));
    });

    test('one entry never exceeds 8 KB', () {
      final ClientErrorReporter r = make();
      r.report(StateError('x' * 5000), StackTrace.fromString('a b c\n' * 3000));
      final String encoded = jsonEncode(r.queue.entries.single.toJson());
      expect(utf8.encode(encoded).length, lessThanOrEqualTo(8 * 1024));
    });

    test('survives a restart and an unreadable file', () async {
      final Directory dir = Directory.systemTemp.createTempSync('cerr');
      addTearDown(() => dir.deleteSync(recursive: true));
      final File f = File('${dir.path}/client_errors.json');
      final ClientErrorQueue q = ClientErrorQueue(file: f);
      await q.load();
      make(queue: q).report(StateError('saved'), null);
      await q.settled();
      final ClientErrorQueue again = ClientErrorQueue(file: f);
      await again.load();
      expect(again.entries.single.message, contains('saved'));
      f.writeAsStringSync('{broken');
      final ClientErrorQueue bad = ClientErrorQueue(file: f);
      await bad.load();
      expect(bad.isEmpty, isTrue);
    });
  });

  group('dedupe', () {
    test('same error within 60 s is queued once, again after', () {
      DateTime now = DateTime(2026, 1, 1, 12);
      final ClientErrorReporter r = make(clock: () => now);
      expect(r.report(StateError('same 123'), null), isTrue);
      now = now.add(const Duration(seconds: 30));
      expect(r.report(StateError('same 456'), null), isFalse);
      expect(r.queue.length, 1);
      now = now.add(const Duration(seconds: 40));
      expect(r.report(StateError('same 789'), null), isTrue);
      expect(r.queue.length, 2);
    });
  });

  group('privacy', () {
    test('phones, urls with query, tokens and e-mails are removed', () {
      final ClientErrorReporter r = make();
      r.report(
        StateError(
          'fail for +998 90 123 45 67 at https://api.rizqim.uz/v1/x?token=abc#h '
          'mail a@b.uz Bearer abcdef0123456789abcdef0123456789',
        ),
        null,
        path: '/orders/15?tab=pay#x',
      );
      final ClientErrorEntry e = r.queue.entries.single;
      expect(e.message, isNot(contains('998')));
      expect(e.message, isNot(contains('rizqim.uz')));
      expect(e.message, isNot(contains('token=')));
      expect(e.message, isNot(contains('a@b.uz')));
      expect(e.message, isNot(contains('abcdef0123')));
      expect(e.path, '/orders/15');
    });

    test(
      'stack frames keep package/dart locations; file paths and tokens go',
      () {
        final ClientErrorReporter r = make();
        r.report(
          StateError('x'),
          StackTrace.fromString(
            '#0      State.setState (package:flutter/src/widgets/framework.dart:5:3)\n'
            '#1      _rootRun (dart:async/zone.dart:1399:13)\n'
            '#2      main (file:///home/ali/projects/app/lib/main.dart:12:7)\n'
            '#3      go abcdefghijklmnopqrstuvwxyz0123456789',
          ),
        );
        final String stack = r.queue.entries.single.stack!;
        expect(
          stack,
          contains('package:flutter/src/widgets/framework.dart:5:3'),
        );
        expect(stack, contains('dart:async/zone.dart:1399:13'));
        expect(stack, isNot(contains('[token]:')));
        expect(stack, isNot(contains('ali')));
        expect(stack, contains('[file]:12:7'));
        expect(stack, isNot(contains('abcdefghij')));
      },
    );

    test('unknown types send the type and a short scrubbed start; FormatException sends no input', () {
      final ClientErrorReporter r = make();
      r.report(_Custom('Ali Valiyev ordered ${'z ' * 200}'), null);
      final ClientErrorEntry e = r.queue.entries.single;
      expect(e.type, '_Custom');
      expect(e.message, startsWith('_Custom: '));
      expect(e.message.length, lessThanOrEqualTo('_Custom: '.length + 120));
      final ClientErrorReporter f = make();
      f.report(
        const FormatException('bad input Ali Valiyev 12.5', 'Ali', 3),
        null,
      );
      expect(f.queue.entries.single.type, 'FormatException');
      expect(f.queue.entries.single.message, isNot(contains('Ali')));
      expect(f.queue.entries.single.message, isNot(contains('12.5')));
    });

    test('coordinates are removed, short numbers stay (D9)', () {
      final ClientErrorReporter r = make();
      r.report(
        StateError('fix at 41.311081, 69.240562 after 3 tries in 12.5 s'),
        null,
      );
      final String message = r.queue.entries.single.message;
      expect(message, isNot(contains('311081')));
      expect(message, isNot(contains('240562')));
      expect(message, contains('[coord], [coord]'));
      expect(message, contains('3 tries in 12.5 s'));
    });

    test('a server refusal is reported by its shape only', () {
      final ClientErrorReporter r = make();
      r.report(
        const ApiException(
          message: 'Ali Valiyev, Chilonzor 5-12 manzilidagi buyurtma topilmadi',
          statusCode: 409,
          reason: 'not_assigned',
        ),
        null,
      );
      final ClientErrorEntry e = r.queue.entries.single;
      expect(e.type, 'ApiException');
      expect(e.message, 'ApiException status=409 reason=not_assigned');
    });

    test('context keeps small facts only', () {
      final ClientErrorReporter r = make();
      r.context
        ..['screen'] = '/tables/3?x=1'
        ..['online'] = true
        ..['customer_phone'] = '998901234567'
        ..['nested'] = <String, Object?>{'a': 1};
      r.report(StateError('e'), null);
      expect(r.queue.entries.single.context, <String, Object?>{
        'screen': '/tables/3',
        'online': true,
      });
    });
  });

  test('platform and release are allowlisted', () {
    expect(normalizePlatform('Android'), 'android');
    expect(normalizePlatform('fuchsia'), 'unknown');
    expect(validRelease('1.2.3+45'), '1.2.3+45');
    expect(validRelease('abc1234'), 'abc1234');
    expect(validRelease('v?'), isNull);
  });

  group('flush', () {
    test(
      'sends batches of 10 with one new key per batch, then empties',
      () async {
        final List<String> keys = <String>[];
        final List<int> sizes = <int>[];
        final ClientErrorReporter r = make(
          transport: (List<Map<String, Object?>> reports, String key) async {
            keys.add(key);
            sizes.add(reports.length);
            expect(reports.first['app'], 'courier');
            expect(reports.first['release'], '1.0.0+1');
            return 202;
          },
        );
        for (var i = 0; i < 25; i++) {
          r.report(StateError('e${String.fromCharCode(97 + i)}'), null);
        }
        await r.flush();
        await r.flush();
        await r.flush();
        expect(sizes, <int>[10, 10, 5]);
        expect(keys.toSet().length, 3);
        expect(r.queue.isEmpty, isTrue);
      },
    );

    test('a failed batch is retried with the same key after the back-off', () {
      fakeAsync((FakeAsync async) {
        final List<String> keys = <String>[];
        final List<int> statuses = <int>[429, 503, 202];
        final ClientErrorReporter r = make(
          clock: () => async.getClock(DateTime(2026)).now(),
          transport: (List<Map<String, Object?>> reports, String key) async {
            keys.add(key);
            return statuses.removeAt(0);
          },
        );
        r.report(StateError('one'), null);
        r.flush();
        async.flushMicrotasks();
        expect(r.currentDelay, const Duration(seconds: 30));
        // inside the delay: no request
        r.flush();
        async.flushMicrotasks();
        expect(keys.length, 1);
        async.elapse(const Duration(seconds: 31));
        r.flush();
        async.flushMicrotasks();
        expect(r.currentDelay, const Duration(seconds: 60));
        async.elapse(const Duration(seconds: 61));
        r.report(StateError('two'), null);
        r.flush();
        async.flushMicrotasks();
        expect(keys.length, 3);
        expect(keys.toSet().length, 1, reason: 'the same batch reuses its key');
        expect(r.currentDelay, Duration.zero);
        // the late error was not part of the stamped batch
        expect(r.queue.length, 1);
      });
    });

    test('network failure backs off; other 4xx drops the batch', () async {
      var mode = 'net';
      final ClientErrorReporter r = make(
        transport: (List<Map<String, Object?>> reports, String key) async {
          if (mode == 'net') throw const SocketException('down');
          return 422;
        },
      );
      r.report(StateError('a'), null);
      await r.flush();
      expect(r.queue.length, 1);
      expect(r.currentDelay, const Duration(seconds: 30));
      mode = '422';
      final ClientErrorReporter r2 = make(
        transport: (List<Map<String, Object?>> reports, String key) async =>
            400,
      );
      r2.report(StateError('b'), null);
      await r2.flush();
      expect(r2.queue.isEmpty, isTrue);
      expect(r2.currentDelay, Duration.zero);
    });

    test(
      'does not send when not allowed (unpaired or offline) or disabled',
      () async {
        var sent = 0;
        var allowed = false;
        final ClientErrorReporter r = make(
          canSend: () => allowed,
          transport: (List<Map<String, Object?>> reports, String key) async {
            sent++;
            return 202;
          },
        );
        r.report(StateError('a'), null);
        await r.flush();
        expect(sent, 0);
        allowed = true;
        r.enabled = false;
        await r.flush();
        expect(sent, 0);
        expect(r.report(StateError('b'), null), isFalse);
      },
    );
  });

  group('queue writes and trimming', () {
    test('a burst of adds is one write', () async {
      final Directory dir = Directory.systemTemp.createTempSync('cerr');
      addTearDown(() => dir.deleteSync(recursive: true));
      final ClientErrorQueue q = ClientErrorQueue(
        file: File('${dir.path}/client_errors.json'),
        writeDelay: const Duration(milliseconds: 50),
      );
      await q.load();
      final ClientErrorReporter r = make(queue: q);
      for (var i = 0; i < 30; i++) {
        r.report(StateError('burst ${String.fromCharCode(97 + i)}'), null);
      }
      expect(
        File('${dir.path}/client_errors.json').existsSync(),
        isFalse,
        reason: 'nothing is written synchronously',
      );
      await Future<void>.delayed(const Duration(milliseconds: 120));
      await q.settled();
      expect(q.writes, 1);
      final ClientErrorQueue again = ClientErrorQueue(
        file: File('${dir.path}/client_errors.json'),
      );
      await again.load();
      expect(again.length, 30);
    });

    test('a stamped batch keeps its body when new errors push the queue over capacity', () async {
      final List<List<Map<String, Object?>>> bodies =
          <List<Map<String, Object?>>>[];
      final List<String> keys = <String>[];
      final List<int> statuses = <int>[503, 202];
      final ClientErrorReporter r = ClientErrorReporter(
        app: CourierErrorApp.courier,
        queue: ClientErrorQueue(capacity: 6),
        canSend: () => true,
        batchSize: 3,
        baseDelay: Duration.zero,
        transport: (List<Map<String, Object?>> reports, String key) async {
          bodies.add(reports);
          keys.add(key);
          return statuses.removeAt(0);
        },
      );
      for (final String c in <String>['a', 'b', 'c', 'd', 'e', 'f']) {
        r.report(StateError('err $c'), null);
      }
      await r.flush(); // stamps a, b, c; 503
      for (final String c in <String>['g', 'h', 'i']) {
        r.report(StateError('err $c'), null);
      }
      expect(r.queue.length, 6);
      expect(
        r.queue.entries
            .take(3)
            .map((ClientErrorEntry e) => e.batchKey)
            .toSet()
            .length,
        1,
      );
      expect(
        r.queue.entries.map((ClientErrorEntry e) => e.message).join(),
        isNot(contains('err d')),
        reason: 'the oldest unstamped entries are trimmed first',
      );
      await r.flush();
      expect(keys.toSet().length, 1);
      expect(
        bodies[1],
        bodies[0],
        reason: 'the retry carries the very same entries',
      );
    });
  });

  group('never throws', () {
    test('report and flush swallow every failure and keep the entry', () async {
      var gateBroken = true;
      var sends = 0;
      final ClientErrorReporter r = make(
        transport: (List<Map<String, Object?>> reports, String key) {
          sends++;
          throw StateError('transport broke');
        },
        canSend: () => gateBroken ? throw StateError('gate broke') : true,
      );
      late bool accepted;
      expect(
        () => accepted = r.report(_BadError(), StackTrace.current),
        returnsNormally,
      );
      expect(
        accepted,
        isTrue,
        reason: 'an error whose toString throws is still queued',
      );
      expect(r.queue.entries.single.type, '_BadError');
      await r.flush(); // gate throws: nothing sent, no back-off, entry stays
      expect(sends, 0);
      expect(r.currentDelay, Duration.zero);
      expect(r.queue.length, 1);
      gateBroken = false;
      await r.flush(); // transport throws: backs off, entry stays
      expect(sends, 1);
      expect(r.currentDelay, const Duration(seconds: 30));
      expect(r.queue.length, 1);
    });

    test('an unwritable file does not throw', () async {
      final ClientErrorQueue q = ClientErrorQueue(
        file: File('/proc/nope/client_errors.json'),
      );
      await q.load();
      make(queue: q).report(StateError('x'), null);
      await q.settled();
      expect(q.length, 1);
    });
  });
}

class _BadError {
  @override
  String toString() => throw StateError('toString broke');
}

class _Custom {
  _Custom(this.text);
  final String text;
  @override
  String toString() => text;
}
