import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:test/test.dart';

import 'support/world.dart';

/// What the store knows of following a courier (wave K3): the ingest token, the numbers, and who says so.
void main() {
  final CourierFixtures fixtures = CourierFixtures();

  test('the paused sample of the contract is read', () {
    final CourierMe me = CourierMe.fromJson(
      fixtures.data('courier.me.tracking'),
    );
    expect(me.gps!.pausedSampleS, 60);
    expect(me.gps!.pausedHeartbeatS, 300);
    expect(me.gps!.idle, isNotNull);
    expect(
      ShiftStartResult.fromJson(fixtures.data('courier.shift_start.tracking'))
          .gps!
          .idle,
      isNull,
    );
  });

  test(
    'the token is not in what is written about an error, nor in its own text',
    () {
      // the shape of the contract: v1.{shift}.{courier}.{store}.{device}.{until}.{signature}
      final String signature = 'aB3_-' * 9;
      final String token = 'v1.4102.41.7.93.1800000000.$signature';
      for (final String text in <String>[
        'Bad state: Bearer $token',
        'Invalid argument: $token',
        'token=$token',
        '{ingest: {token: $token, url: https://api.example.uz/x}}',
      ]) {
        expect(scrubText(text), isNot(contains(signature)), reason: text);
        expect(scrubText(text), isNot(contains('aB3_-aB3')), reason: text);
      }
      final Ingest ingest = Ingest(
        token: token,
        expiresAt: null,
        url: 'https://api.example.uz/x',
      );
      expect('$ingest', isNot(contains('v1.')));
    },
  );

  group('the store', () {
    late World w;
    setUp(() => w = World());
    tearDown(() => w.close());

    Map<Object?, Object?> lastStart() =>
        w.server.requests
                .lastWhere((o) => o.uri.path.endsWith('/shift/start'))
                .data!
            as Map<Object?, Object?>;

    test('a server that does not track: nothing said, nothing asked', () async {
      await w.start();
      expect(w.store.trackingKnown, isTrue);
      expect(w.store.ingest, isNull);
      expect(w.store.gps, isNull);
      await w.store.startShift(takeover: true);
      expect(lastStart().containsKey('location_enabled'), isFalse);
      expect(w.store.ingest, isNull);
    });

    test('the token comes with the shift and goes with it', () async {
      w.server.couriers[sardor]!
        ..tracked = true
        ..shift = null;
      await w.start();
      // the store follows its couriers: known before the shift, so that the courier can be told first
      expect(w.store.gps, isNotNull);
      expect(w.store.ingest, isNull);

      await w.store.startShift(locationEnabled: true);
      expect(lastStart()['location_enabled'], isTrue);
      final String token = w.store.ingest!.token;
      expect(token, isNotEmpty);
      expect(w.store.ingest!.url, startsWith('https://'));

      await w.store.endShift();
      // at once, not with the next answer
      expect(w.store.ingest, isNull);
      expect(w.store.gps, isNotNull);
    });

    test(
      'switched off in the store: the next answer takes the token away',
      () async {
        w.server.couriers[sardor]!.tracked = true;
        await w.start();
        expect(w.store.ingest, isNotNull);
        w.server.couriers[sardor]!.tracked = false;
        await w.store.refresh(unconditional: true);
        expect(w.store.trackingKnown, isTrue);
        expect(w.store.ingest, isNull);
        expect(w.store.gps, isNull);
      },
    );

    test(
      'a restart without a connection: not known, which is not "switched off"',
      () async {
        w.server.couriers[sardor]!.tracked = true;
        await w.start();
        await w.idle();
        // the token is never written to the phone by the store
        final String token = w.store.ingest!.token;
        expect(w.disk.docs.toString(), isNot(contains(token)));

        w.server.offline = true;
        await w.restart();
        expect(w.store.session, CourierSession.active);
        expect(w.store.trackingKnown, isFalse);
        expect(w.store.ingest, isNull);
        w.server.offline = false;
        await w.store.refresh();
        await w.idle();
        expect(w.store.trackingKnown, isTrue);
        expect(w.store.ingest, isNotNull);
      },
    );

    test(
      'a store that requires tracking refuses a phone without a location',
      () async {
        w.server.couriers[sardor]!
          ..tracked = true
          ..shift = null;
        await w.start();
        w.server.couriers[sardor]!.settings['tracking_required'] = true;
        await expectLater(
          w.store.startShift(locationEnabled: false),
          refusal(RefusalReason.trackingRequired),
        );
        // A store that does not insist refuses nobody, and that is how a store begins
        w.server.couriers[sardor]!.settings.remove('tracking_required');
        await w.store.refresh(unconditional: true);
        expect(w.store.settings!.trackingRequired, isFalse);
        await w.store.startShift(locationEnabled: false);
        expect(w.store.onShift, isTrue);
      },
    );

    test('a sign-out forgets the token', () async {
      w.server.couriers[sardor]!.tracked = true;
      await w.start();
      expect(w.store.ingest, isNotNull);
      await w.store.signOut();
      expect(w.store.ingest, isNull);
      expect(w.store.gps, isNull);
      expect(w.store.trackingKnown, isFalse);
    });
  });
}
