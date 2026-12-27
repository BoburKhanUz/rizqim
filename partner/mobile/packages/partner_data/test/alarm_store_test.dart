import 'dart:math';

import 'package:fake_async/fake_async.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/src/repository/alarm_store.dart';
import 'package:test/test.dart';

final DateTime t0 = DateTime.utc(2027, 1, 15, 8);

OpenAlert row(
  int id, {
  int version = 1,
  String state = 'ringing',
  int storeId = 7,
  DateTime? ringAt,
  DateTime? until,
  bool ring = true,
}) => OpenAlert(
  id: id,
  orderUuid: 'order-$id',
  shortCode: 'A$id',
  storeId: storeId,
  branchId: 12,
  kind: 'accept',
  state: state,
  tier: 1,
  ring: ring,
  type: 'delivery',
  paid: false,
  version: version,
  startedAt: t0.add(Duration(seconds: id)),
  phoneRingAt: ringAt ?? t0,
  ringUntil: until ?? t0.add(const Duration(minutes: 10)),
);

void main() {
  late DateTime phone;
  late AlarmStore store;

  setUp(() {
    phone = t0;
    store = AlarmStore(clock: ServerClock(phone: () => phone), timers: false);
  });

  List<int> ids(List<OpenAlert> rows) => <int>[
    for (final OpenAlert a in rows) a.id,
  ];
  void list(List<OpenAlert> rows) => store.applyList(store.beginList(), rows);

  group('what wins', () {
    test('a list asked for earlier never replaces a later one', () {
      final int first = store.beginList();
      final int second = store.beginList();
      expect(store.applyList(second, <OpenAlert>[]), isTrue);
      expect(store.applyList(first, <OpenAlert>[row(1)]), isFalse);
      expect(store.open, isEmpty);
    });

    test('a 304 makes every list asked for before it old news too', () {
      list(<OpenAlert>[row(1)]);
      final int slow = store.beginList();
      store.confirm(store.beginList());
      expect(store.applyList(slow, <OpenAlert>[]), isFalse);
      expect(ids(store.open), <int>[1]);
    });

    test('an older version never replaces a newer one', () {
      list(<OpenAlert>[row(1, version: 3)]);
      list(<OpenAlert>[row(1, version: 2)]);
      expect(store.open.single.version, 3);
    });

    test(
      'a closed alarm does not come back from a list that was under way',
      () {
        list(<OpenAlert>[row(1, version: 2)]);
        final int underWay = store.beginList();
        store.close(1, 3, AlertState.acked);
        store.applyList(underWay, <OpenAlert>[row(1, version: 2)]);
        expect(store.open, isEmpty);
      },
    );

    test('nor does one whose closing arrived before the alarm itself', () {
      store.close(1, 2, AlertState.voided);
      list(<OpenAlert>[row(1)]);
      expect(store.open, isEmpty);
    });

    test('an alarm with a higher version than its closing rings again', () {
      store.close(1, 2, AlertState.acked);
      list(<OpenAlert>[row(1, version: 3)]);
      expect(ids(store.open), <int>[1]);
    });

    test('a late closing of an older version does not silence a newer one', () {
      list(<OpenAlert>[row(1, version: 5)]);
      store.close(1, 4, AlertState.acked);
      expect(ids(store.open), <int>[1]);
    });

    test('after the own answer only a list asked for later counts', () {
      list(<OpenAlert>[row(1)]);
      final int underWay = store.beginList();
      store.orderAnswered('order-1');
      expect(store.open, isEmpty);
      store.applyList(underWay, <OpenAlert>[row(1)]);
      expect(store.open, isEmpty);
      // The server says it waits still: the answer did not count there
      list(<OpenAlert>[row(1)]);
      expect(ids(store.open), <int>[1]);
    });

    test('only rows that ring, of the own store', () {
      store.belongTo(7);
      list(<OpenAlert>[
        row(1),
        row(2, state: 'acked'),
        row(3, storeId: 9),
        row(4, state: 'some_new_state'),
      ]);
      expect(ids(store.open), <int>[1]);
    });

    test('after a sign-out a list of the person before is thrown away', () {
      final int underWay = store.beginList();
      store.clear();
      expect(store.applyList(underWay, <OpenAlert>[row(1)]), isFalse);
      expect(store.open, isEmpty);
    });
  });

  group('what sounds', () {
    test('only once the turn of the phones came, until ring_until, by the '
        'clock of the server', () {
      store.clock.observe(t0);
      list(<OpenAlert>[
        row(
          1,
          ringAt: t0.add(const Duration(seconds: 15)),
          until: t0.add(const Duration(minutes: 10)),
        ),
      ]);
      expect(store.sounding, isEmpty);
      store.clock.observe(t0.add(const Duration(seconds: 15)));
      expect(ids(store.sounding), <int>[1]);
      // A phone clock set forward changes nothing
      phone = t0.add(const Duration(hours: 5));
      expect(ids(store.sounding), <int>[1]);
      store.clock.observe(t0.add(const Duration(minutes: 10)));
      expect(store.sounding, isEmpty);
      expect(ids(store.open), <int>[1], reason: 'it still waits');
    });

    test('muted here: open, without a sound; its successor is heard', () {
      list(<OpenAlert>[row(1), row(2)]);
      store.muteHere(1);
      expect(ids(store.sounding), <int>[2]);
      expect(ids(store.open), <int>[1, 2]);
      list(<OpenAlert>[row(1, version: 2), row(2)]);
      expect(ids(store.sounding), <int>[2]);
    });

    test('not for this person: open without a sound, until the server says '
        'that it is their turn', () {
      list(<OpenAlert>[row(1, ring: false), row(2)]);
      expect(ids(store.open), <int>[1, 2]);
      expect(ids(store.sounding), <int>[2]);
      // The escalation reached them: the version of the alarm need not move
      list(<OpenAlert>[row(1), row(2)]);
      expect(ids(store.sounding), <int>[1, 2]);
      list(<OpenAlert>[row(1, ring: false), row(2)]);
      expect(ids(store.sounding), <int>[2]);
    });

    test('a push rang this phone for it: it sounds before the list says so, '
        'and the next list decides', () {
      list(<OpenAlert>[row(1, ring: false)]);
      store.called(1);
      expect(ids(store.sounding), <int>[1]);
      // Nothing else is known of an alarm no list has, and a mute here stays
      store.called(9);
      expect(ids(store.open), <int>[1]);
      store.muteHere(1);
      store.called(1);
      expect(store.sounding, isEmpty);
      list(<OpenAlert>[row(2, ring: false)]);
      final int before = store.beginList();
      store.called(2);
      expect(ids(store.sounding), <int>[2]);
      // An answer that was under way when the push came knows nothing of it
      store.applyList(before, <OpenAlert>[row(2, ring: false)]);
      expect(ids(store.sounding), <int>[2]);
      list(<OpenAlert>[row(2, ring: false)]);
      expect(store.sounding, isEmpty);
      // "As before" is an answer too
      store.called(2);
      store.confirm(store.beginList());
      expect(store.sounding, isEmpty);
    });

    test('quiet while the person accepts, loud again without a result', () {
      list(<OpenAlert>[row(1)]);
      store.deciding('order-1', now: true);
      expect(store.sounding, isEmpty);
      store.deciding('order-1', now: false);
      expect(ids(store.sounding), <int>[1]);
    });

    test('a change is told at the moment an alarm starts and ends', () {
      fakeAsync((FakeAsync async) {
        final AlarmStore live = AlarmStore(
          clock: ServerClock(
            phone: () => t0.add(async.elapsed),
            elapsed: () => async.elapsed,
          ),
        );
        live.clock.observe(t0);
        live.applyList(live.beginList(), <OpenAlert>[
          row(
            1,
            ringAt: t0.add(const Duration(seconds: 15)),
            until: t0.add(const Duration(seconds: 40)),
          ),
        ]);
        final List<int> heard = <int>[];
        live.changes.listen((_) => heard.add(live.sounding.length));
        async.elapse(const Duration(seconds: 14));
        expect(heard, isEmpty);
        async.elapse(const Duration(seconds: 2));
        expect(heard.last, 1);
        async.elapse(const Duration(seconds: 30));
        expect(heard.last, 0);
        live.dispose();
        async.flushMicrotasks();
        expect(async.pendingTimers, isEmpty);
      });
    });
  });

  test('closed tells which notification to take away, once', () async {
    final List<String> told = <String>[];
    store.closed.listen(
      (AlarmClosed c) => told.add('${c.alertId}:${c.state.name}'),
    );
    list(<OpenAlert>[row(1), row(2), row(3), row(4)]);
    store.close(1, 2, AlertState.voided);
    store.close(1, 2, AlertState.voided);
    store.orderAnswered('order-2');
    list(<OpenAlert>[row(4)]);
    store.clear();
    await Future<void>.delayed(Duration.zero);
    expect(told, <String>['1:voided', '2:acked', '3:unknown', '4:unknown']);
  });

  // The server's truth moves on its own; answers and events reach the phone in any order, late, twice or never.
  for (final int seed in <int>[1, 7, 42, 2027, 48213377]) {
    test('random orders of answers and events, seed $seed', () {
      final Random random = Random(seed);
      for (int round = 0; round < 60; round++) {
        _Run(random).play();
      }
    });
  }
}

class _ServerAlarm {
  _ServerAlarm(this.id);
  final int id;
  int version = 1;
  bool ringing = true;

  /// The step it was closed at.
  int? closedAt;
}

/// One random history of a store, with the rules checked after every step.
class _Run {
  _Run(this.random);

  final Random random;
  final AlarmStore store = AlarmStore(
    clock: ServerClock(phone: () => t0),
    timers: false,
  );
  final Map<int, _ServerAlarm> server = <int, _ServerAlarm>{};

  /// Requests the server has not seen yet, and answers on their way.
  final List<({int request, int sentAt})> sent =
      <({int request, int sentAt})>[];
  final List<({int request, int sentAt, List<OpenAlert> rows})> answers =
      <({int request, int sentAt, List<OpenAlert> rows})>[];
  final List<({int id, int version})> closings = <({int id, int version})>[];
  final Map<int, int> closedHere = <int, int>{};
  final Map<int, int> answeredAt = <int, int>{};
  final Map<int, int> shown = <int, int>{};
  int step = 0;
  int applied = 0;
  int appliedSentAt = -1;
  List<OpenAlert> newest = <OpenAlert>[];

  List<OpenAlert> get truth => <OpenAlert>[
    for (final _ServerAlarm a in server.values)
      if (a.ringing) row(a.id, version: a.version),
  ];

  T take<T>(List<T> from) => from.removeAt(random.nextInt(from.length));

  void play() {
    for (step = 0; step < 80; step++) {
      switch (random.nextInt(9)) {
        case 0:
          final int id = server.length + 1;
          server[id] = _ServerAlarm(id);
        case 1:
          final List<_ServerAlarm> open = _ringing;
          if (open.isNotEmpty) take(open).version++;
        case 2:
          final List<_ServerAlarm> open = _ringing;
          if (open.isNotEmpty) _close(take(open));
        case 3 || 4:
          sent.add((request: store.beginList(), sentAt: step));
        case 5:
          if (sent.isNotEmpty) {
            final ({int request, int sentAt}) s = take(sent);
            answers.add((request: s.request, sentAt: s.sentAt, rows: truth));
          }
        case 6 || 7:
          if (answers.isNotEmpty) _arrive(take(answers));
        case 8:
          if (closings.isNotEmpty) {
            final ({int id, int version}) c = random.nextBool()
                ? take(closings)
                : closings[random.nextInt(closings.length)]; // comes again
            store.close(c.id, c.version, AlertState.acked);
            closedHere[c.id] = max(closedHere[c.id] ?? 0, c.version);
            shown.remove(c.id);
          } else if (store.open.isNotEmpty) {
            // The own answer went through
            final OpenAlert mine =
                store.open[random.nextInt(store.open.length)];
            final _ServerAlarm a = server[mine.id]!;
            if (a.ringing) _close(a);
            store.orderAnswered(mine.orderUuid);
            answeredAt[mine.id] = step;
            shown.remove(mine.id);
          }
      }
      check();
    }
    // The line is good again: the next list is exactly the server's
    final int request = store.beginList();
    _arrive((request: request, sentAt: step, rows: truth));
    expect(
      <String>[for (final OpenAlert a in store.open) '${a.id}v${a.version}'],
      <String>[for (final OpenAlert a in truth) '${a.id}v${a.version}'],
    );
  }

  List<_ServerAlarm> get _ringing => <_ServerAlarm>[
    for (final _ServerAlarm a in server.values)
      if (a.ringing) a,
  ];

  void _close(_ServerAlarm a) {
    a
      ..ringing = false
      ..version += 1
      ..closedAt = step;
    closings.add((id: a.id, version: a.version));
  }

  void _arrive(({int request, int sentAt, List<OpenAlert> rows}) a) {
    final bool taken = store.applyList(a.request, a.rows);
    expect(taken, a.request > applied, reason: 'step $step');
    if (!taken) return;
    applied = a.request;
    appliedSentAt = a.sentAt;
    newest = a.rows;
    // What this list lacks may ring again with any version later
    shown.removeWhere((int id, _) => !a.rows.any((OpenAlert r) => r.id == id));
  }

  void check() {
    final Map<int, OpenAlert> open = <int, OpenAlert>{
      for (final OpenAlert a in store.open) a.id: a,
    };
    for (final OpenAlert a in open.values) {
      final _ServerAlarm s = server[a.id]!;
      expect(
        a.version,
        greaterThanOrEqualTo(shown[a.id] ?? 0),
        reason: 'step $step: ${a.id} went back to an older version',
      );
      shown[a.id] = a.version;
      expect(
        a.version,
        greaterThan(closedHere[a.id] ?? 0),
        reason: 'step $step: ${a.id} is closed and shown',
      );
      expect(
        s.ringing || s.closedAt! >= appliedSentAt,
        isTrue,
        reason: 'step $step: ${a.id} was closed before the list was asked for',
      );
      final int? answered = answeredAt[a.id];
      expect(
        answered == null || appliedSentAt >= answered,
        isTrue,
        reason: 'step $step: ${a.id} came back after the own answer',
      );
    }
    // Nothing that rings is lost: the newest list had it and nobody closed it since
    for (final OpenAlert a in newest) {
      if (server[a.id]!.ringing) {
        expect(
          open,
          contains(a.id),
          reason: 'step $step: ${a.id} rings and is not shown',
        );
      }
    }
  }
}
