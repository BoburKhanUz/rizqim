import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:test/test.dart';

import 'support/crash_storage.dart';
import 'support/world.dart';

/// Random days of two couriers on one phone against the fake server: presses, presses again with another code, lost
/// answers, 5xx, 401, 403, 413, 422 (one op, the whole request), 429, pages that are not the server's, slow and
/// repeated answers, a dead process or a dead battery at any write, a disk that is full for a while, a clock that jumps,
/// the app in the background, live events that are lost or late, another phone, cancellations, reassignments. A failure names its seed; the list is fixed, so it is the same everywhere.
const List<int> seeds = <int>[
  1, 2, 3, 5, 7, 11, 13, 17, 19, 23, 29, 31, 37, 41, 43, 47, 53, 59, 61, 67, //
  71, 73, 79, 83, 89, 97, 101, 103, 107, 109, 113, 127, 131, 137, 139, 149, //
  151, 157, 163, 167, 173, 179, 181, 191, 193, 197, 199, 211, 223, 227, 2027,
];
const int steps = 160;
const String otherPhone = '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1a99';
const String customerPhone = '+998901234567';

/// A code that no other text of the fixtures contains.
const String goodCode = '735908';

/// Longer than the server takes: 422 for this op.
const String longCode = '1234567890';

class Press {
  Press(this.courier, this.action, {this.offline, this.at, this.after = 0});
  final int courier;
  final QueuedAction action;

  /// How it has to leave the first time, going by what the phone's last request met; `null`: cannot be told.
  final bool? offline;

  /// The server's time of the press; `null`: the phone could not know it.
  final DateTime? at;

  /// How many exchanges had ended by then.
  final int after;

  /// What the courier was told is saved.
  Json? content;
}

class Day {
  Day(this.seed)
    : random = Random(seed),
      w = World(seed: seed)..withLive = true;

  final int seed;
  final Random random;
  final World w;
  int current = sardor;

  /// Acknowledged presses by `op_id`.
  final Map<String, Press> presses = <String, Press>{};

  /// Presses the phone refused or did not live to acknowledge.
  int unacknowledged = 0;
  final Set<String> seen = <String>{};

  /// Refused actions the courier was shown, and those of them that the app closed itself.
  final Set<String> shown = <String>{};
  final Set<String> closed = <String>{};
  final Set<String> acknowledged = <String>{};
  bool front = true;

  /// Requests of an earlier process or session: their ends tell this one nothing.
  final Set<RequestOptions> former = Set<RequestOptions>.identity();
  final List<Completer<void>> gates = <Completer<void>>[];
  final Map<String, int> versions = <String, int>{};
  final Map<String, int> counts = <String, int>{};
  final List<String> log = <String>[];

  bool chance(int percent) => random.nextInt(100) < percent;
  T pick<T>(List<T> all) => all[random.nextInt(all.length)];

  /// A while passes for what is under way; a request that hangs stays so.
  Future<void> turns([int n = 25]) async {
    for (var i = 0; i < n; i++) {
      await Future<void>.delayed(Duration.zero);
    }
  }

  Future<void> begin() async {
    w.openShift(botir);
    for (final int c in <int>[sardor, botir]) {
      w.server.couriers[c]!.settings.addAll(<String, Object?>{
        'fail_wait_s': 300,
        'fail_return_after_s': 300,
      });
    }
    w.server.pickupRequiresReady = true;
    await w.boot();
    watch();
    await signIn();
  }

  void watch() {
    versions.clear();
    final CourierStore store = w.store;
    store.addListener(() {
      for (final Delivery d in store.deliveries) {
        final int before = versions[d.uuid] ?? 0;
        expect(
          d.version,
          greaterThanOrEqualTo(before),
          reason: '${d.uuid} went back',
        );
        versions[d.uuid] = d.version;
      }
    });
  }

  /// An online call a screen waits for, unless it hangs.
  Future<void> online(Future<Object?> Function() call) async {
    var done = false;
    unawaited(
      call()
          .then(
            (Object? _) {},
            onError: (Object e) {
              // Refused or no connection; anything else is a mistake
              if (e is! CourierApiException && e is! StateError) throw e;
            },
          )
          .whenComplete(() => done = true),
    );
    for (var i = 0; i < 20 && !done; i++) {
      await turns(5);
    }
  }

  void openGates() {
    for (final Completer<void> g in gates) {
      g.complete();
    }
    gates.clear();
  }

  /// Actions that waited when a process or a session ended: offline from then on, sent before or not.
  final Set<String> interrupted = <String>{};

  void newPage() {
    former.addAll(w.server.requests);
    interrupted.addAll(
      w.store.queue.pendingAll.map((QueuedAction a) => a.opId),
    );
  }

  /// Whether a press now has no connection, by the last read or batch that ended.
  bool? get cutOff {
    final CourierStore s = w.store;
    if (s.refresher.running || s.sending) return null;
    if (s.senderHalt != SenderHalt.none) return true;
    final List<FakeExchange> all = w.server.exchanges;
    bool counts(FakeExchange e) =>
        !former.contains(e.request) &&
        RegExp(r'/(courier/(deliveries|me|sync)|auth/refresh)$')
            .hasMatch(e.request.uri.path) &&
        // The access token lives 15 minutes: a read whose refresh went well tells by itself
        (e.failed ||
            e.status != 200 ||
            !e.request.uri.path.endsWith('/refresh'));
    for (var i = all.length - 1; i >= 0; i--) {
      final FakeExchange e = all[i];
      if (!counts(e)) continue;
      // A read and a batch under way together, or the one right behind the other: whose end the phone saw last cannot
      // be told (a refusal takes a little longer from the server's end to the store than an answer)
      final int from = max(0, min(e.after, i) - 1);
      if (all
          .sublist(from, i)
          .any(
            (FakeExchange o) =>
                counts(o) &&
                o.failed != e.failed &&
                o.request.uri.path != e.request.uri.path,
          )) {
        return null;
      }
      if (e.failed) return true;
      if (e.status! >= 400) return null;
      // Asked to wait: nobody sends
      return s.nextSendAt == null ? false : null;
    }
    return true;
  }

  Future<void> signIn() async {
    newPage();
    // The app's sign-in screen comes after whatever hung (AuthSession takes the tokens of a refresh that was under way
    // for the former courier: reported, not this package's)
    openGates();
    await turns();
    await w.client.auth.signInUser(
      w.server.session(current, deviceUuid: w.device),
    );
    try {
      await w.store.signIn();
    } on CourierApiException {
      // No connection, the app is off, a 500: tried again on a later step
    }
  }

  Future<void> press(Future<QueuedAction> Function() call) async {
    final CourierStore s = w.store;
    final bool? offline = cutOff;
    final DateTime phone = w.phoneNow();
    final bool knowsTime =
        s.clock.skew != null &&
        s.clock.now().difference(w.server.now).abs() < second;
    try {
      final QueuedAction a = await call();
      final Press p = presses[a.opId] ??= Press(
        current,
        a,
        offline: offline,
        after: w.server.exchanges.length,
        // Not moved behind the press before it, after the clock went back
        at: knowsTime && a.occurredAt == phone ? w.server.now : null,
      );
      expect(p.action.toString(), a.toString(), reason: 'an op_id used twice');
      if (a.isPending) p.content = Map<String, Object?>.of(a.payload);
    } on SyncStorageCrash {
      unacknowledged++;
    } on ActionAlreadySentException catch (e) {
      count('corrected too late');
      expect(e.action.isPending, isTrue);
      // Or its first request is being made
      expect(sentOps(e.action.opId) || restarted || w.store.sending, isTrue);
    }
  }

  static const Duration second = Duration(seconds: 1);
  bool restarted = false;

  bool sentOps(String opId) =>
      w.batches.any((Json b) => w.opIdsOf(b).contains(opId));

  void count(String what) =>
      counts.update(what, (int n) => n + 1, ifAbsent: () => 1);

  /// What the courier would press now, sometimes nonsense.
  Future<void> act() async {
    final CourierStore s = w.store;
    if (s.deliveries.isEmpty) return;
    final Delivery d = pick(s.deliveries);
    final CourierPoint? at = chance(50)
        ? const CourierPoint(41.28, 69.21, acc: 9)
        : null;
    Future<QueuedAction> deliver() => s.delivered(
      d.uuid,
      cashCollected: !chance(5),
      code: d.confirmation == ConfirmationMode.byCode && !chance(10)
          ? (chance(70)
                ? goodCode
                : chance(40)
                ? '000000'
                : longCode)
          : null,
      at: at,
    );
    final List<QueuedAction> waiting = s.pendingActions
        .where(
          (QueuedAction a) =>
              a.type == CourierOpType.delivered && a.payload['code'] != null,
        )
        .toList();
    if (waiting.isNotEmpty && chance(20)) {
      // The customer says the code again
      final QueuedAction a = pick(waiting);
      final Object? before = a.payload['code'];
      return press(() async {
        final QueuedAction b;
        try {
          b = await s.delivered(
            a.deliveryUuid,
            cashCollected: a.payload['cash_collected']! as bool,
            code: before == goodCode ? '000000' : goodCode,
          );
        } on SyncStorageCrash {
          // Not saved, the courier hears; should the phone die now, the disk may hold the one or the other
          expect(a.payload['code'], before);
          presses[a.opId]?.content = null;
          rethrow;
        }
        if (identical(a, b)) {
          expect(b.payload['code'], isNot(before));
          count('corrected');
        }
        return b;
      });
    }
    if (chance(12)) {
      return press(
        pick(<Future<QueuedAction> Function()>[
          () => s.pickedUp(d.uuid),
          () => s.arrived(d.uuid),
          deliver,
          () => s.failed(d.uuid, reason: 'absent'),
          () => s.returned(d.uuid),
        ]),
      );
    }
    switch (d.state) {
      case DeliveryState.offered:
        final bool yes = chance(80);
        await online(
          () => yes ? s.accept(d.uuid) : s.decline(d.uuid, reason: 'too_far'),
        );
      case DeliveryState.accepted:
        await press(() => s.pickedUp(d.uuid));
      case DeliveryState.pickedUp:
        await press(
          d.flags.handoverPending
              ? () => s.pickedUp(d.uuid)
              : chance(90)
              ? () => s.arrived(d.uuid, at: at, far: chance(20))
              : () => s.failed(d.uuid, reason: 'wrong_address', note: 'yo‘q'),
        );
      case DeliveryState.atCustomer:
        await press(
          chance(75)
              ? deliver
              : () => s.failed(d.uuid, reason: 'absent', callAttempts: 3),
        );
      case DeliveryState.failed:
      case DeliveryState.canceled:
        await press(() => s.returned(d.uuid));
      case DeliveryState.delivered:
      case DeliveryState.released:
      case DeliveryState.unknown:
        break;
    }
  }

  void storeSide() {
    final List<FakeDelivery> open = <FakeDelivery>[
      for (final FakeDelivery d in w.server.deliveries.values)
        if (d.courierId != null &&
            !<String>['delivered', 'canceled', 'released'].contains(d.state))
          d,
    ];
    if (open.length < 6 && chance(60)) {
      w.server.addDelivery(
        courierId: chance(75) ? current : pick(<int>[sardor, botir]),
        state: pick(<String>['offered', 'accepted', 'accepted']),
        confirmation: chance(50) ? 'code' : 'none',
        code: goodCode,
        cash: chance(70),
        ready: chance(80),
      );
      return;
    }
    if (open.isEmpty) return;
    final FakeDelivery d = pick(open);
    switch (random.nextInt(6)) {
      case 0:
        w.server.cancel(d.uuid);
      case 1:
        w.server.reassign(d.uuid, d.courierId == sardor ? botir : sardor);
      case 2:
        if (d.state == 'offered' || d.state == 'accepted') {
          w.server.release(d.uuid);
        }
      case 3:
        if (d.state == 'failed') w.server.retryFailed(d.uuid);
      case 4:
        w.server.lockDelivery(d.uuid, times: 1 + random.nextInt(2));
      case 5:
        w.server.markReady(d.uuid);
    }
  }

  Completer<void> gate() {
    final Completer<void> g = Completer<void>();
    gates.add(g);
    return g;
  }

  void trouble() {
    final FakeCourierServer s = w.server;
    final String path = pick(<String>[
      '/courier/sync', '/courier/sync', '/courier/sync', //
      '/courier/deliveries', '/courier/me', '/auth/refresh', '/v1/',
    ]);
    switch (random.nextInt(18)) {
      case 0:
        s.offline = true;
      case 1:
      case 2:
        s.offline = false;
      case 3:
      case 4:
        s.fault(path, kind: FaultKind.lostAnswer, times: 1 + random.nextInt(3));
      case 5:
        s.fault(
          path,
          kind: FaultKind.status,
          status: pick(<int>[500, 502, 503]),
        );
      case 6:
        s.fault(
          path,
          kind: FaultKind.status,
          fixture: 'error.429.too_many_requests',
          headers: <String, String>{'Retry-After': '5'},
        );
      case 7:
        s.fault(path, kind: FaultKind.slow, gate: gate());
      case 8:
        s.fault(path, kind: FaultKind.stale, gate: gate());
      case 9:
        s.expireAccess();
      case 10:
        chance(50) ? s.killRefresh() : s.revoke(current);
      case 11:
        s.couriers[current]!.appOn = !s.couriers[current]!.appOn;
      case 12:
        if (chance(50)) {
          s.couriers[current]!.shiftDevice = otherPhone;
        } else {
          w.disk.failNext.add(pick(WriteFault.values));
        }
      case 13:
        s.envelopeErrors = <String>['sent_at'];
      case 14:
        s.fault('/courier/sync', kind: FaultKind.status, status: 413);
      case 15:
        s.fault(
          path,
          kind: FaultKind.html,
          status: pick(<int>[200, 200, 403, 502]),
        );
      case 16:
        w.disk.full = true;
      case 17:
        w.live
          ..releaseHeld(reversed: chance(50))
          ..mode = pick(FakeLiveMode.values);
    }
  }

  /// The process dies (or the battery): whatever was not on the disk is gone.
  Future<void> die() async {
    newPage();
    // What was under way reaches the server or not, the old process never hears of it
    await w.store.dispose();
    if (w.disk.dead || chance(40)) w.disk.powerOn();
    w.disk
      ..powerOffAt = null
      ..failNext.clear();
    restarted = true;
    front = true;
    await w.boot();
    watch();
    // As the app starts (SessionController)
    await (w.client.auth.user != null ? w.store.restore() : w.store.signOut());
  }

  Future<void> step() async {
    if (chance(15)) w.disk.full = false;
    if (chance(15)) w.server.envelopeErrors = const <String>[];
    final int dice = random.nextInt(100);
    if (dice < 38) {
      log.add('act');
      await act();
    } else if (dice < 51) {
      log.add('store');
      storeSide();
    } else if (dice < 64) {
      log.add('trouble');
      trouble();
    } else if (dice < 70) {
      log.add('time');
      w.pass(Duration(seconds: random.nextInt(900)));
    } else if (dice < 77) {
      log.add('sync');
      if (w.store.owner != null) unawaited(w.store.syncNow());
    } else if (dice < 86) {
      log.add('refresh');
      if (w.store.owner != null) {
        unawaited(w.store.refresh(unconditional: chance(30)));
      }
    } else if (dice < 89) {
      log.add('die');
      if (chance(60)) {
        w.disk
          ..powerOffAt = w.disk.writes + random.nextInt(4)
          ..powerOffAs = pick(WriteFault.values);
        await act();
        await turns();
      }
      await die();
    } else if (dice < 91) {
      log.add('change');
      openGates();
      await turns();
      await seeIssues();
      await w.signOut();
      current = current == sardor ? botir : sardor;
      await signIn();
    } else if (dice < 93) {
      log.add('gates');
      openGates();
    } else if (dice < 95) {
      log.add('ground');
      front = !front;
      w.store.setForeground(front);
    } else if (dice < 97) {
      log.add('clock');
      w.phoneError = Duration(minutes: random.nextInt(600) - 300);
    } else {
      log.add('heal');
      w.server.faults.clear();
      w.server
        ..offline = false
        ..envelopeErrors = const <String>[];
      w.disk.full = false;
      w.server.couriers[current]!.appOn = true;
      // Taken by another phone, or over with a session that ended (or waiting for its orders since then)
      if (w.store.shiftOnOtherDevice ||
          (w.store.session == CourierSession.active &&
              !w.server.isOnShift(current))) {
        await online(() => w.store.startShift(takeover: true));
      }
      if (w.store.owner != null) unawaited(w.store.refresh());
    }
    final bool settled = chance(70);
    if (settled) await turns();
    if (w.store.session != CourierSession.active && chance(60)) {
      await signIn();
      if (settled) await turns();
    }
    check();
    if (settled && !w.store.refresher.running && !w.store.sending) {
      checkDisk();
      checkView();
    }
  }

  /// The courier reads what was refused.
  Future<void> seeIssues() async {
    for (final QueuedAction a in w.store.issues.toList()) {
      if (chance(50)) continue;
      check();
      try {
        await w.store.acknowledgeIssue(a.opId);
        acknowledged.add(a.opId);
      } on SyncStorageCrash {
        // Still there
        if (!w.store.issues.contains(a)) acknowledged.add(a.opId);
      }
    }
  }

  /// Customers are on the disk only where the app itself still shows them, codes only with their action.
  void checkDisk() {
    final CourierStore s = w.store;
    w.disk.docs.forEach((String key, String text) {
      if (!key.startsWith('snapshot')) {
        expect(text, isNot(contains(customerPhone)));
        return;
      }
      expect(key, 'snapshot_7_${s.owner?.courierId}');
      final Json copy = jsonDecode(text) as Json;
      for (final Object? j in copy['deliveries']! as List<Object?>) {
        final Delivery d = Delivery.fromJson(j! as Json);
        if (!d.hasPersonalData) continue;
        count('customers on the disk');
        expect(s.confirmed(d.uuid)?.hasPersonalData, isTrue, reason: d.uuid);
        // Of an action that ended two hours ago nobody is shown
        expect(s.delivery(d.uuid)!.hasPersonalData, isTrue);
      }
    });
    if (s.queue.compactionPending) return;
    final Set<Object?> kept = <Object?>{
      for (final QueuedAction a in <QueuedAction>[
        ...s.queue.pendingAll,
        ...allIssues,
      ])
        a.payload['code'],
    };
    for (final String code in <String>[goodCode, longCode]) {
      if (w.disk.everything.contains(code)) expect(kept, contains(code));
    }
  }

  List<QueuedAction> get allIssues => <QueuedAction>[
    for (final int c in <int>[sardor, botir])
      ...w.store.queue.issues(CourierOwner(storeId: 7, courierId: c)),
  ];

  /// After a good read, whenever it was, the app shows what the server has.
  void checkView() {
    final CourierStore s = w.store;
    expect(
      w.live.courierId,
      front && s.owner != null ? s.owner!.courierId : null,
    );
    if (log.last != 'refresh' && log.last != 'heal' ||
        !front ||
        s.owner == null ||
        s.refreshError != null ||
        s.refreshedAt != w.phoneNow()) {
      return;
    }
    final Map<String, Json> server = <String, Json>{
      for (final Json j in w.server.activeFor(current)) j['uuid']! as String: j,
    };
    // An action whose answer was lost may have changed the server since
    bool open(String uuid) => s.pendingFor(uuid).isNotEmpty;
    count('compared');
    if (s.pendingActions.isEmpty) {
      expect(
        jsonEncode(<Json>[for (final Delivery d in s.deliveries) d.raw]),
        jsonEncode(server.values.toList()),
      );
      return;
    }
    for (final String uuid in server.keys) {
      if (open(uuid)) continue;
      expect(jsonEncode(s.confirmed(uuid)?.raw), jsonEncode(server[uuid]));
    }
    for (final Delivery d in s.deliveries) {
      if (server.containsKey(d.uuid)) continue;
      expect(open(d.uuid), isTrue, reason: '${d.uuid} is not the courier\'s');
      // Read before the answer of its own action was lost: known to be gone only from the next list on
      if (d.hasPersonalData) expect(d.state, DeliveryState.delivered);
    }
  }

  void check() {
    expect(w.server.violations, isEmpty);
    expect(w.store.queue.damagedLines, 0);
    // Nothing lost: every press is waiting, shown as refused, or the server has its final answer
    final Set<String> waiting = <String>{
      for (final QueuedAction a in w.store.queue.pendingAll) a.opId,
    };
    final Set<String> done = <String>{
      for (final FakeAppliedOp o in w.server.applied) o.opId,
    };
    for (final QueuedAction a in allIssues) {
      shown.add(a.opId);
      if (!a.outcome!.closedHere) continue;
      closed.add(a.opId);
      // Closed for what is wrong with this very op, and with all that was entered
      expect(a.payload['code'], longCode, reason: '$a');
    }
    final Set<String> listed = <String>{
      for (final QueuedAction a in allIssues) a.opId,
    };
    for (final String id in closed) {
      expect(listed.contains(id) || acknowledged.contains(id), isTrue);
    }
    for (final String id in presses.keys) {
      expect(
        waiting.contains(id) || done.contains(id) || closed.contains(id),
        isTrue,
        reason: id,
      );
    }
    // Nothing invented: the server and the journal know only what was pressed (or refused by a dying disk)
    seen.addAll(
      waiting.union(done).union(closed).difference(presses.keys.toSet()),
    );
    expect(seen.length, lessThanOrEqualTo(unacknowledged));
    // Everybody's own
    for (final FakeAppliedOp o in w.server.applied) {
      final Press? p = presses[o.opId];
      if (p != null) expect(o.courierId, p.courier);
    }
  }

  /// Every op in every request: the same but for the one flag, which follows the real connection.
  /// Its first attempt ended before the batch was made: no answer to the refresh of the access token it needed.
  bool refreshFailed(Press p, String opId) => w.server.exchanges
      .skip(p.after)
      .takeWhile(
        (FakeExchange e) =>
            !e.request.uri.path.endsWith('/courier/sync') ||
            !w.opIdsOf(e.request.data! as Json).contains(opId),
      )
      .any(
        (FakeExchange e) =>
            e.failed && e.request.uri.path.endsWith('/auth/refresh'),
      );

  void checkAttempts() {
    final Map<RequestOptions, int?> status =
        Map<RequestOptions, int?>.identity()
          ..addEntries(<MapEntry<RequestOptions, int?>>[
            for (final FakeExchange e in w.server.exchanges)
              MapEntry<RequestOptions, int?>(e.request, e.status),
          ]);
    final Map<String, List<(Json, int?)>> attempts =
        <String, List<(Json, int?)>>{};
    for (final RequestOptions r in w.requests('/courier/sync')) {
      for (final Object? op in (r.data! as Json)['ops']! as List<Object?>) {
        (attempts[(op! as Json)['op_id']! as String] ??= <(Json, int?)>[]).add((
          op as Json,
          status[r],
        ));
      }
    }
    attempts.forEach((String opId, List<(Json, int?)> all) {
      final Json first = all.first.$1;
      var wasOffline = false;
      // Refused as a whole in the same breath: sent again at once, it is still the first attempt
      var firstTry = true;
      // Pressed before the phone knew the server's time: the time is put right once it does
      final bool timed = presses[opId]?.action.skewMs != null;
      Json rest(Json op) => <String, Object?>{
        ...op,
        'offline': null,
        if (!timed) 'occurred_at': null,
      };
      for (final (Json op, int? answer) in all) {
        final bool offline = op['offline']! as bool;
        expect(jsonEncode(rest(op)), jsonEncode(rest(first)));
        expect(offline || (firstTry && !wasOffline), isTrue, reason: '$all');
        if (offline && !wasOffline && !firstTry) count('went offline');
        wasOffline = offline;
        firstTry = firstTry && <int>[401, 413, 422].contains(answer);
      }
      final Press? p = presses[opId];
      if (p?.offline != null) {
        count('pressed ${p!.offline! ? 'offline' : 'online'}');
        if (p.offline! ||
            !(interrupted.contains(opId) || refreshFailed(p, opId))) {
          expect(first['offline'], p.offline, reason: '${p.action} $all');
        }
      }
      if (p?.content != null) {
        expect(jsonEncode(first['payload']), jsonEncode(p!.content));
      }
    });
    for (final FakeAppliedOp o in w.server.applied) {
      final DateTime? at = presses[o.opId]?.at;
      if (at == null || o.shift.abs() > second) continue;
      count('timed');
      expect(o.occurredAt.difference(at).abs(), lessThan(second * 2));
    }
  }

  Future<void> end() async {
    openGates();
    w.server
      ..faults.clear()
      ..envelopeErrors = const <String>[]
      ..offline = false;
    w.disk
      ..failNext.clear()
      ..full = false;
    w.live.mode = FakeLiveMode.normal;
    w.store.setForeground(front = true);
    for (final FakeCourierAccount c in w.server.couriers.values) {
      c
        ..appOn = true
        ..shiftDevice = w.device;
    }
    for (final FakeDelivery d in w.server.deliveries.values) {
      d.retries = 0;
    }
    await w.idle();
    if (w.store.owner != null) await w.store.refresh();
    for (final int c in <int>[current, current == sardor ? botir : sardor]) {
      if (c != current || w.store.session != CourierSession.active) {
        if (w.store.owner != null) await w.signOut();
        current = c;
        await signIn();
      }
      w.store.sender.resume();
      await w.store.refresh(unconditional: true);
      await w.idle();
      await w.store.syncNow();
      await w.idle();
      expect(w.store.pendingActions, isEmpty);
      check();
      for (final QueuedAction a in w.store.issues.toList()) {
        await w.store.acknowledgeIssue(a.opId);
        acknowledged.add(a.opId);
      }

      // The app shows exactly what the server has
      await w.store.refresh();
      final Conditional<DeliveryPage> fresh = await w.store.api
          .activeDeliveries();
      expect(
        jsonEncode(<Json>[for (final Delivery d in w.store.deliveries) d.raw]),
        jsonEncode(<Json>[
          for (final Delivery d in fresh.value!.deliveries) d.raw,
        ]),
      );
      final Json shift = w.server.couriers[c]!.shift!;
      expect(
        w.store.shift?.uuid,
        shift['state'] == 'open' ? shift['uuid'] : null,
      );
    }
    check();
    await w.signOut();
    expect(w.store.queue.pendingAll, isEmpty);

    // Once each, and in the order of the presses for every delivery
    final Map<String, int> last = <String, int>{};
    final Set<String> once = <String>{};
    // Plan 7.2: a refusal only an online op gets, whose answer was lost, is decided once more as an offline op's
    final Map<String, FakeAppliedOp> anew = <String, FakeAppliedOp>{};
    for (final FakeAppliedOp o in w.server.applied) {
      if (!o.offline && FakeCourierServer.onlineOnly.contains(o.reason)) {
        final Iterable<FakeAppliedOp> again = w.server.applied.where(
          (FakeAppliedOp b) => b.opId == o.opId && !identical(b, o),
        );
        if (again.isNotEmpty) anew[o.opId] = o;
      }
    }
    for (final FakeAppliedOp o in w.server.applied) {
      if (identical(anew[o.opId], o)) {
        count('decided anew');
        continue;
      }
      expect(once.add(o.opId), isTrue, reason: 'twice: $o');
      if (anew.containsKey(o.opId)) expect(o.offline, isTrue, reason: '$o');
      final String line = '${o.courierId} ${o.deliveryUuid}';
      expect(o.seq, greaterThan(last[line] ?? -1), reason: '$o');
      last[line] = o.seq;
      count('${o.type} ${o.status}');
      // No refusal is swallowed
      if (o.status == 'rejected') {
        expect(shown, contains(o.opId), reason: '$o');
      }
    }
    expect(once, containsAll(presses.keys.toSet().difference(closed)));
    expect(once.intersection(closed), isEmpty);
    for (final String _ in closed) {
      count('closed here');
    }
    checkAttempts();

    // Signed out: nothing of a customer, no code
    expect(w.disk.everything, isNot(contains(customerPhone)));
    expect(w.disk.everything, isNot(contains(goodCode)));
    await w.close();
  }
}

void main() {
  final Map<String, int> total = <String, int>{};
  for (final int seed in seeds) {
    test('seed $seed', () async {
      final Day day = Day(seed);
      await day.begin();
      for (var i = 0; i < steps; i++) {
        try {
          await day.step();
        } on Object {
          printOnFailure('seed $seed, step $i: ${day.log.join(' ')}');
          rethrow;
        }
      }
      await day.end();
      day.counts.forEach(
        (String k, int n) =>
            total.update(k, (int o) => o + n, ifAbsent: () => n),
      );
    });
  }

  test('the days were worth it: every kind of answer came up', () {
    for (final String type in <String>[
      'picked_up', 'arrived', 'delivered', 'failed', 'returned', //
    ]) {
      expect(total['$type applied'], greaterThan(20), reason: '$total');
      expect(total['$type rejected'], greaterThan(5), reason: '$total');
    }
    for (final String what in <String>[
      'compared', 'customers on the disk', 'timed', 'pressed online', //
      'pressed offline', 'went offline', 'corrected too late', 'closed here',
    ]) {
      expect(total[what], greaterThan(20), reason: '$what of $total');
    }
    expect(total['corrected'], greaterThan(3), reason: '$total');
  });
}
