import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_cashier/src/features/courier_cash/courier_cash_attempt.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// K2-FT: a courier's movement whose answer was lost outlives the app and the person at the till. The till is one disk
/// ([Till.disk]), one secure storage and one server; each [Till.start] is the app started again.
class Till {
  Till({SyncStorage? disk}) : disk = disk ?? MemorySyncStorage();

  final SyncStorage disk;
  final MemoryKeyValueStore secrets = MemoryKeyValueStore();
  final MemoryKeyValueStore credentials = MemoryKeyValueStore();
  late final P22 p = P22(
    store: credentials,
    courierCash: UnansweredCourierCash(storage: disk, secrets: secrets),
  );
  late CashierHarness h = p.h;

  FakePosState get state => p.state;
  FakeCashierBackend get backend => p.backend;

  Map<String, String> get docs => (disk as MemorySyncStorage).docs;

  Iterable<RequestOptions> get writes => h.adapter.to('POST', '/courier-cash');
  Set<Object?> get keys => <Object?>{
    for (final RequestOptions r in writes) r.headers['Idempotency-Key'],
  };
  List<Map<String, Object?>> get moves => <Map<String, Object?>>[
    for (final Map<String, Object?> m in backend.movements)
      if (m['category'] == 'courier') m,
  ];

  /// The app is killed and started again [later], locked; the same disk, the same server.
  Future<void> restart(WidgetTester tester, {Duration later = Duration.zero}) =>
      () async {
        await tester.pumpWidget(const SizedBox());
        await tester.pump(const Duration(seconds: 1));
        final DateTime now = h.now.add(later);
        p.h.now = now; // the server's clock
        h = CashierHarness(
          adapter: p.h.adapter,
          store: credentials,
          courierCash: UnansweredCourierCash(storage: disk, secrets: secrets),
        )..now = now;
        await settle(tester, h.client.auth.restore());
        await pumpCashier(tester, h);
      }();
}

void main() {
  Finder byKey(String key) => find.byKey(ValueKey<String>(key));
  bool enabled(WidgetTester tester, String key) =>
      tester.widget<RzButton>(byKey(key)).onPressed != null;

  const String kamola = 'Kamola Karimova';
  const String malika = 'Malika Rahimova';

  Future<void> signIn(WidgetTester tester, Till t, String name) async {
    await tester.tap(find.text(name));
    await tester.pumpAndSettle();
    final Object? id = t.state.staff.firstWhere(
      (Map<String, Object?> s) => s['name'] == name,
    )['id'];
    await typePin(tester, t.state.pins[id]!);
    await openSection(tester, 'Smena');
  }

  Future<void> signOut(WidgetTester tester, Till t) async {
    unawaited(t.h.client.auth.signOutStaff());
    await tester.pumpAndSettle();
  }

  /// The next write reaches the server or not; its answer never comes.
  void lose(Till t, {required bool reaches}) {
    var left = 1;
    t.h.adapter.respond = (RequestOptions o) {
      if (left == 0 ||
          o.method != 'POST' ||
          !o.uri.path.contains('/courier-cash/')) {
        return null;
      }
      left--;
      if (reaches) {
        t.state.handle(
          o.method,
          o.uri.path,
          o.uri.queryParameters,
          o.data,
          (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
          idempotencyKey: o.headers['Idempotency-Key'] as String?,
        );
      }
      throw DioException.connectionError(requestOptions: o, reason: 'lost');
    };
  }

  Future<void> count(WidgetTester tester, String som, {String? note}) async {
    await tapKey(tester, 'courier-43');
    await enter(tester, 'courier-amount', som);
    if (note != null) await enter(tester, 'courier-note', note);
    await tapKey(tester, 'courier-confirm');
    await tapButton(tester, 'Ha, sanadim');
  }

  /// Kamola takes 20 000 of the 60 000 Bekzod (43) owes; the answer is lost.
  Future<Till> lostReceive(
    WidgetTester tester, {
    bool reaches = true,
    SyncStorage? disk,
  }) async {
    final Till t = Till(disk: disk);
    t.backend.seedCouriers();
    t.state.openShift(openingCash: '100000.00');
    await pumpHome(tester, t.h);
    await openSection(tester, 'Smena');
    await tapKey(tester, 'courier-receive');
    lose(t, reaches: reaches);
    await count(tester, '20000');
    expect(byKey('courier-unanswered'), findsOneWidget);
    expect(t.moves, hasLength(reaches ? 1 : 0));
    return t;
  }

  /// From the shift screen: the only thing offered for the courier is that movement.
  Future<void> onlyThatMovement(WidgetTester tester) async {
    expect(byKey('courier-kept'), findsOneWidget);
    await tapKey(tester, 'courier-kept-receive');
    expect(find.text('Javobi kelmagan: ${uzs(20000)}'), findsOneWidget);
    await tapKey(tester, 'courier-43');
    expect(byKey('courier-amount'), findsNothing);
    expect(byKey('courier-confirm'), findsNothing);
    expect(byKey('courier-resend'), findsOneWidget);
  }

  int owed(Till t) =>
      t.backend.couriers.singleWhere((FakeCourier c) => c.id == 43).balance;

  testWidgets(
    'the till off for a day, the shift closed meanwhile: only that movement, the same key, written once',
    (WidgetTester tester) async {
      final Till t = await lostReceive(tester);
      t.state.shift = null;
      // The server's short memory of requests (24 h) is over: only the movement's own key is left
      t.state.replayIdempotent = false;
      await t.restart(tester, later: const Duration(days: 1));
      await signIn(tester, t, kamola);
      await onlyThatMovement(tester);
      await tapKey(tester, 'courier-resend');
      expect(find.textContaining('qabul qilindi'), findsOneWidget);
      expect(t.keys, hasLength(1));
      expect(t.moves, hasLength(1));
      expect(owed(t), 4000000);
      expect(t.docs, isEmpty);
      expect(byKey('courier-unanswered'), findsNothing);
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(byKey('courier-kept'), findsNothing);
    },
  );

  testWidgets(
    'it never reached the server and the shift is closed: settled, told so, counted anew in the next shift',
    (WidgetTester tester) async {
      final Till t = await lostReceive(tester, reaches: false);
      t.state.shift = null;
      await t.restart(tester, later: const Duration(days: 1));
      await signIn(tester, t, malika);
      await onlyThatMovement(tester);
      await tapKey(tester, 'courier-resend');
      expect(t.moves, isEmpty);
      expect(t.docs, isEmpty);
      expect(byKey('courier-unanswered'), findsNothing);
      expect(
        find.descendant(
          of: byKey('courier-refusal'),
          matching: find.textContaining('Yangi smena oching'),
        ),
        findsOneWidget,
      );
      await tester.pageBack();
      await tester.pumpAndSettle();
      await enter(tester, 'opening-cash', '100000');
      await tapKey(tester, 'shift-open');
      await tapKey(tester, 'courier-receive');
      await count(tester, '20000');
      expect(t.moves, hasLength(1));
      expect(t.keys, hasLength(2));
      expect(owed(t), 4000000);
    },
  );

  for (final bool reached in <bool>[true, false]) {
    testWidgets(
      'another cashier on the same till, ${reached ? 'it reached the server' : 'it did not'}: that movement, once',
      (WidgetTester tester) async {
        final Till t = await lostReceive(tester, reaches: reached);
        await signOut(tester, t);
        await signIn(tester, t, malika);
        await onlyThatMovement(tester);
        await tapKey(tester, 'courier-resend');
        expect(t.keys, hasLength(1));
        expect(t.moves, hasLength(1));
        expect(owed(t), 4000000);
        expect(t.docs, isEmpty);
      },
    );
  }

  testWidgets(
    'a cashier without the permission sees that it is there and cannot touch it; it waits for one who has it',
    (WidgetTester tester) async {
      final Till t = await lostReceive(tester);
      final Set<Object?> before = t.docs.keys.toSet();
      final List<String> cashier = t.state.rolePermissions['cashier']!;
      final List<String> had = <String>[...cashier];
      cashier.removeWhere(
        (String x) => <String>{
          'pos.cash_in_out',
          'pos.open_shift',
          'pos.close_shift',
        }.contains(x),
      );
      await t.restart(tester);
      await signIn(tester, t, kamola);
      expect(byKey('courier-kept'), findsOneWidget);
      expect(enabled(tester, 'courier-kept-receive'), isFalse);
      expect(t.docs.keys.toSet(), before);
      cashier
        ..clear()
        ..addAll(had);
      await signOut(tester, t);
      await signIn(tester, t, malika);
      await onlyThatMovement(tester);
      // The right was taken away after the page was opened: nothing is settled by that
      t.h.adapter.respond = (RequestOptions o) => o.method == 'POST'
          ? const FakeResponse(403, <String, Object?>{
              'success': false,
              'message': "Bu amal uchun ruxsat yo'q.",
              'data': <String, Object?>{},
            })
          : null;
      await tapKey(tester, 'courier-resend');
      expect(byKey('courier-unanswered'), findsOneWidget);
      expect(
        find.descendant(
          of: byKey('courier-refusal'),
          matching: find.textContaining("Sizda bu amal uchun ruxsat yo'q"),
        ),
        findsOneWidget,
      );
      expect(t.docs.keys.toSet(), before);
      t.h.adapter.respond = null;
      await tapKey(tester, 'courier-resend');
      expect(t.moves, hasLength(1));
      expect(t.docs, isEmpty);
    },
  );

  testWidgets("with a note and a manager's PIN: the same person sends the very same request after a restart; neither is in the "
      'plain file, nor a name', (WidgetTester tester) async {
    final Till t = Till();
    t.backend.seedCouriers();
    t.state.openShift();
    t.state.rolePermissions['cashier']!.remove('pos.cash_in_out');
    await pumpHome(tester, t.h);
    await openSection(tester, 'Smena');
    await tapKey(tester, 'courier-receive');
    await count(tester, '20000', note: 'Bekzod 901234567');
    lose(t, reaches: true);
    await typePin(tester, '5926');
    expect(byKey('courier-unanswered'), findsOneWidget);
    final Map<String, Object?> body =
        jsonDecode(jsonEncode(t.writes.last.data)) as Map<String, Object?>;
    final String token = body['approval_token']! as String;
    expect(t.docs, hasLength(1));
    final String file = '${t.docs}';
    for (final String never in <String>[
      'Bekzod',
      '901234567',
      token,
      'Kamola',
    ]) {
      expect(file, isNot(contains(never)));
    }
    await t.restart(tester);
    await signIn(tester, t, kamola);
    await onlyThatMovement(tester);
    await tapKey(tester, 'courier-resend');
    expect(find.text("Menejer tasdig'i"), findsNothing);
    expect(jsonDecode(jsonEncode(t.writes.last.data)), body);
    expect(t.state.replayed, 1);
    expect(t.moves, hasLength(1));
    expect(t.docs, isEmpty);
    expect(t.secrets.values, isEmpty);
  });

  testWidgets(
    'the terminal is disconnected and paired to another store: nothing is shown or sent there; back in the first it is',
    (WidgetTester tester) async {
      final Till t = await lostReceive(tester);
      unawaited(t.h.client.auth.forgetTerminal());
      await tester.pumpAndSettle();
      t.state.bootstrapExtras['store'] = <String, Object?>{
        'id': 99,
        'name': "Boshqa restoran",
      };
      await settle(tester, t.h.client.auth.pairTerminal('ABCD-EFGH'));
      await tester.pumpAndSettle();
      await signIn(tester, t, kamola);
      expect(byKey('courier-kept'), findsNothing);
      await tapKey(tester, 'courier-receive');
      expect(find.textContaining('Javobi kelmagan'), findsNothing);
      expect(t.docs, hasLength(1));
      expect(t.writes, hasLength(1));

      unawaited(t.h.client.auth.forgetTerminal());
      await tester.pumpAndSettle();
      t.state.bootstrapExtras.remove('store');
      await settle(tester, t.h.client.auth.pairTerminal('ABCD-EFGH'));
      await tester.pumpAndSettle();
      await signIn(tester, t, kamola);
      await onlyThatMovement(tester);
      await tapKey(tester, 'courier-resend');
      expect(t.moves, hasLength(1));
      expect(t.keys, hasLength(1));
    },
  );

  testWidgets(
    'a damaged file: said for that courier, no new sum until a person has looked; the others go on',
    (WidgetTester tester) async {
      final Till t = await lostReceive(tester);
      t.docs.updateAll(
        (String k, String v) => v.replaceFirst('20000', '90000'),
      );
      await t.restart(tester);
      await signIn(tester, t, kamola);
      await tapKey(tester, 'courier-kept-receive');
      await tapKey(tester, 'courier-43');
      expect(byKey('courier-damaged'), findsOneWidget);
      expect(byKey('courier-amount'), findsNothing);
      expect(byKey('courier-resend'), findsNothing);
      await tapKey(tester, 'courier-dismiss');
      await tapButton(tester, "Yo'q");
      expect(byKey('courier-damaged'), findsOneWidget);
      await tapKey(tester, 'courier-other');
      await tapKey(tester, 'courier-41');
      expect(byKey('courier-amount'), findsOneWidget);
      await tapKey(tester, 'courier-other');
      await tapKey(tester, 'courier-43');
      await tapKey(tester, 'courier-dismiss');
      await tapButton(tester, 'Ha, tekshirdim');
      expect(byKey('courier-amount'), findsOneWidget);
      expect(t.docs, isEmpty);
      expect(t.writes, hasLength(1), reason: 'nothing was sent by itself');
    },
  );

  testWidgets(
    'the server finds no such shift or courier: kept, and a person may end it',
    (WidgetTester tester) async {
      final Till t = await lostReceive(tester, reaches: false);
      t.backend.couriers.removeWhere((FakeCourier c) => c.id == 43);
      await tapKey(tester, 'courier-resend');
      expect(byKey('courier-unanswered'), findsOneWidget);
      expect(t.docs, hasLength(1));
      await tapKey(tester, 'courier-dismiss');
      await tapButton(tester, 'Ha, tekshirdim');
      expect(byKey('courier-unanswered'), findsNothing);
      expect(t.docs, isEmpty);
    },
  );

  testWidgets(
    'a disk that hangs: the money is still taken, X and Z do not wait for it, and the cashier is told',
    (WidgetTester tester) async {
      final Till t = Till(disk: _HangingStorage());
      t.backend.seedCouriers();
      t.state.openShift(openingCash: '100000.00');
      await pumpHome(tester, t.h);
      await openSection(tester, 'Smena');
      await tapKey(tester, 'x-report');
      expect(find.text('Savdo'), findsOneWidget);
      await tapButton(tester, 'Yopish');
      await tapKey(tester, 'courier-receive');
      await tester.pump(const Duration(seconds: 2));
      await tester.pumpAndSettle();
      expect(byKey('courier-kept-unread'), findsOneWidget);
      await tapKey(tester, 'courier-43');
      await enter(tester, 'courier-amount', '20000');
      await tapKey(tester, 'courier-confirm');
      lose(t, reaches: true);
      await tester.tap(find.text('Ha, sanadim'));
      await tester.pump(const Duration(milliseconds: 500));
      await tester.pump(const Duration(seconds: 2));
      await tester.pumpAndSettle();
      expect(byKey('courier-unanswered'), findsOneWidget);
      expect(byKey('courier-not-on-disk'), findsOneWidget);
      await tester.tap(byKey('courier-resend'));
      await tester.pump(const Duration(milliseconds: 500));
      await tester.pump(const Duration(seconds: 2));
      await tester.pumpAndSettle();
      expect(t.moves, hasLength(1));
      await tester.pageBack();
      await tester.pumpAndSettle();
      await tapKey(tester, 'z-open');
      await enter(tester, 'denom-10000', '12');
      await tapKey(tester, 'z-close');
      expect(t.state.shift, isNull);
      await tester.pump(const Duration(seconds: 5));
    },
  );

  testWidgets('kept on the till: X opens, the shift closes, nothing asks', (
    WidgetTester tester,
  ) async {
    final Till t = await lostReceive(tester);
    await t.restart(tester);
    await signIn(tester, t, malika);
    await tester.drag(find.byType(ListView).first, const Offset(0, -500));
    await tester.pumpAndSettle();
    await tapKey(tester, 'x-report');
    expect(find.text('Savdo'), findsOneWidget);
    await tapButton(tester, 'Yopish');
    await tapKey(tester, 'z-open');
    await enter(tester, 'denom-10000', '12');
    await tapKey(tester, 'z-close');
    expect(t.state.shift, isNull);
    // Offered with no shift open too
    await onlyThatMovement(tester);
    await tapKey(tester, 'courier-resend');
    expect(t.moves, hasLength(1));
  });

  group('on a real disk', () {
    late Directory dir;
    const CourierCashSlot slot = CourierCashSlot(
      7,
      CourierCashDirection.payout,
      41,
    );
    const CourierCashSending sending = CourierCashSending(
      request: CourierCashRequest(
        amount: PosMoney.som(20000),
        shiftUuid: 'shift-1',
        courierName: 'Sardor',
      ),
      key: 'key-1',
    );

    setUp(() => dir = Directory.systemTemp.createTempSync('courier_cash'));
    tearDown(() => dir.deleteSync(recursive: true));

    UnansweredCourierCash open() =>
        UnansweredCourierCash(storage: FileSyncStorage(dir));

    test('written before it goes out, read back, gone when settled', () async {
      final UnansweredCourierCash one = open();
      await one.load();
      await one.put(slot, sending);
      expect(one.onDisk(slot), isTrue);
      final UnansweredCourierCash two = open();
      await two.load();
      expect(two[slot]!.key, 'key-1');
      expect(two[slot]!.request.amount, const PosMoney.som(20000));
      expect(two[slot]!.request.shiftUuid, 'shift-1');
      expect(two[slot]!.request.courierName, isNull);
      two.settle(slot, 'another');
      expect(two[slot], isNotNull);
      two.settle(slot, 'key-1');
      await two.put(
        const CourierCashSlot(7, CourierCashDirection.receive, 1),
        sending,
      );
      final UnansweredCourierCash three = open();
      await three.load();
      expect(three[slot], isNull);
      expect(three.of(7, CourierCashDirection.receive).keys, <int>[1]);
    });

    test('whatever is in the folder, it opens', () async {
      final Map<String, String> files = <String, String>{
        'doc_7.payout.1.json': '',
        'doc_7.payout.2.json': 'nonsense',
        'doc_7.payout.3.json': '00000000 {"key":"k"}',
        'doc_other.json': '{}',
        'doc_7.payout.4.json.tmp': 'torn',
      };
      files.forEach(
        (String name, String text) =>
            File('${dir.path}/$name').writeAsStringSync(text),
      );
      File('${dir.path}/doc_7.payout.5.json').writeAsBytesSync(<int>[255, 254]);
      final UnansweredCourierCash kept = open();
      await kept.load();
      expect(kept.loadFailed, isFalse);
      expect(kept.of(7, CourierCashDirection.payout), isEmpty);
      expect(kept.damagedOf(7, CourierCashDirection.payout), <int>{1, 2, 3, 5});
      kept.dismiss(const CourierCashSlot(7, CourierCashDirection.payout, 2));
      expect(kept.damagedOf(7, CourierCashDirection.payout), <int>{1, 3, 5});
    });

    test('a folder that cannot be written: kept in the app, said', () async {
      final File file = File('${dir.path}/file')..writeAsStringSync('');
      final UnansweredCourierCash kept = UnansweredCourierCash(
        storage: FileSyncStorage(Directory('${file.path}/below')),
      );
      await kept.load();
      await kept.put(slot, sending);
      expect(kept[slot], isNotNull);
      expect(kept.onDisk(slot), isFalse);
      kept.settle(slot, 'key-1');
      expect(kept[slot], isNull);
    });
  });
}

/// A disk that never answers.
class _HangingStorage extends MemorySyncStorage {
  Future<T> _never<T>() => Completer<T>().future;

  @override
  Future<List<String>> docKeys() => _never();

  @override
  Future<String?> readDoc(String key) => _never();

  @override
  Future<void> writeDoc(String key, String content) => _never();

  @override
  Future<void> deleteDoc(String key) => _never();
}
