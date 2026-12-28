import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/queue/unseen_paid_orders.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// H2-P: a paid online order rings the phones of the store until somebody says "Ko'rdim"; the till can say it.
/// The fake server of the partner app: the row's `awaits_seen` and `POST /pos/order-alerts/{uuid}/ack`.
class SeenServer {
  SeenServer(this.p) {
    p.h.adapter.respond = _respond;
  }

  final P22 p;

  /// Orders whose alarm nobody has answered.
  final Set<String> ringing = <String>{};

  /// What the server answers to a press instead of taking it.
  FakeResponse? refusal;

  Completer<void>? hold;

  /// Paid by Click: the server accepted it by itself.
  String paidOrder({int minutesAgo = 2}) {
    final String uuid = p.backend.seedOnlineOrder(
      minutesAgo: minutesAgo,
      customer: 'Aziz',
      emit: false,
    );
    p.backend.onlineOrders.last.addAll(<String, Object?>{
      'status': 'accepted',
      'payment_method': 'click',
      'payment_status': 'paid',
    });
    return uuid;
  }

  List<RequestOptions> get presses =>
      p.h.adapter.to('POST', '/pos/order-alerts/').toList();

  FakeResponse? _respond(RequestOptions o) {
    final String path = o.uri.path;
    if (o.method == 'GET' &&
        path.endsWith('/v1/pos/orders') &&
        o.uri.queryParameters['scope'] != 'incoming' &&
        o.uri.queryParameters['scope'] != 'closed') {
      final FakeResponse r = p.state.handle(
        o.method,
        path,
        o.uri.queryParameters,
        o.data,
        (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
      );
      final Object? body = r.body;
      if (r.status != 200 || body is! Map) return null;
      return FakeResponse(200, <String, Object?>{
        ...body.cast<String, Object?>(),
        'data': <Object?>[
          for (final Map<String, Object?> row
              in (body['data']! as List<Object?>).cast<Map<String, Object?>>())
            <String, Object?>{
              ...row,
              if (ringing.contains(row['uuid'])) 'awaits_seen': true,
            },
        ],
      });
    }
    final RegExpMatch? m = RegExp(r'/pos/order-alerts/([^/]+)/ack$')
        .firstMatch(path);
    if (m == null || o.method != 'POST') return null;
    final FakeResponse? no = refusal;
    if (no != null) return no;
    ringing.remove(m.group(1));
    return FakeResponse(200, <String, Object?>{
      'success': true,
      'message': 'OK',
      'data': <String, Object?>{
        'id': 5013,
        'order_uuid': m.group(1),
        'state': 'acked',
      },
    });
  }
}

FakeResponse refusalOf(int status, String reason) =>
    FakeResponse(status, <String, Object?>{
      'success': false,
      'message': 'Server matni $status',
      'data': <String, Object?>{'reason': reason},
    });

void main() {
  late P22 p;
  late SeenServer server;

  // In the test's own zone (its clock), not in setUp
  void start({SyncStore? offlineStore}) {
    p = P22(offlineStore: offlineStore);
    server = SeenServer(p);
  }

  Finder button(String uuid) => find.byKey(ValueKey<String>('seen-$uuid'));
  final Finder section = find.byKey(const ValueKey<String>('queue-unseen'));

  Future<void> openQueue(
    WidgetTester tester, {
    String? name,
    Size? size,
  }) async {
    await pumpHome(
      tester,
      p.h,
      name: name ?? 'Kamola Karimova',
      size: size ?? const Size(1280, 800),
    );
    await openSection(tester, 'Navbat');
  }

  /// The queue is read again (as a real-time event does).
  Future<void> reread(WidgetTester tester) async {
    start();
    await tester.tap(find.byTooltip('Yangilash'));
    await tester.pumpAndSettle();
  }

  testWidgets('a paid order nobody has seen: "Ko\'rdim" answers it once', (
    WidgetTester tester,
  ) async {
    start();
    final String uuid = server.paidOrder();
    server.ringing.add(uuid);
    await openQueue(tester);
    expect(section, findsOneWidget);
    expect(find.text("To'langan, hali ko'rilmagan (1)"), findsOneWidget);
    expect(find.text('Ochiq buyurtmalar (1)'), findsOneWidget);

    await tapKey(tester, 'seen-$uuid');
    expect(server.presses, hasLength(1));
    expect(server.presses.single.uri.path, endsWith('/order-alerts/$uuid/ack'));
    expect(section, findsNothing);
    expect(find.byKey(ValueKey<String>('open-$uuid')), findsOneWidget);
  });

  testWidgets('no sign from the server (flag off, no alarm): as today', (
    WidgetTester tester,
  ) async {
    start();
    server.paidOrder();
    await openQueue(tester);
    expect(find.text('Ochiq buyurtmalar (1)'), findsOneWidget);
    expect(section, findsNothing);
    expect(find.text("Ko'rdim"), findsNothing);
    expect(server.presses, isEmpty);
  });

  testWidgets('pressed twice while the first is on its way: one request', (
    WidgetTester tester,
  ) async {
    start();
    final String uuid = server.paidOrder();
    server.ringing.add(uuid);
    await openQueue(tester);
    final Completer<void> slow = Completer<void>();
    p.h.adapter.holdPaths['/order-alerts/'] = slow;
    await tester.tap(button(uuid));
    await tester.pump(const Duration(milliseconds: 50));
    await tester.tap(button(uuid), warnIfMissed: false);
    await tester.pump();
    expect(server.presses, hasLength(1));

    // The rest of the till is not waiting for it
    await tester.tap(find.byKey(ValueKey<String>('open-$uuid')));
    await tester.pump();
    slow.complete();
    await tester.pumpAndSettle();
    expect(section, findsNothing);
  });

  testWidgets('a list read before the press does not bring it back', (
    WidgetTester tester,
  ) async {
    start();
    final String uuid = server.paidOrder();
    server.ringing.add(uuid);
    await openQueue(tester);
    await tapKey(tester, 'seen-$uuid');
    server.ringing.add(uuid);
    await reread(tester);
    expect(section, findsNothing);
  });

  testWidgets('answered meanwhile by a phone: gone with the next read', (
    WidgetTester tester,
  ) async {
    start();
    final String uuid = server.paidOrder();
    server.ringing.add(uuid);
    await openQueue(tester);
    server.ringing.clear();
    await reread(tester);
    expect(section, findsNothing);
    expect(server.presses, isEmpty);
  });

  for (final (int status, String reason) in <(int, String)>[
    (403, 'partner_app_off'),
    (404, 'not_found'),
    (422, 'decision_required'),
  ]) {
    testWidgets('$status $reason: the row goes, nothing is said', (
      WidgetTester tester,
    ) async {
      start();
      final String uuid = server.paidOrder();
      server
        ..ringing.add(uuid)
        ..refusal = refusalOf(status, reason);
      await openQueue(tester);
      await tapKey(tester, 'seen-$uuid');
      expect(section, findsNothing);
      expect(find.textContaining('Server matni'), findsNothing);
      expect(find.byType(Dialog), findsNothing);
      expect(find.byType(SnackBar), findsNothing);
    });
  }

  for (final (int status, String reason) in <(int, String)>[
    (429, 'too_many_requests'),
    (500, 'server_error'),
  ]) {
    testWidgets('$status: a quiet line, the button stays', (
      WidgetTester tester,
    ) async {
      start();
      final String uuid = server.paidOrder();
      server
        ..ringing.add(uuid)
        ..refusal = refusalOf(status, reason);
      await openQueue(tester);
      await tapKey(tester, 'seen-$uuid');
      expect(find.text(SeenTexts.uz.later), findsOneWidget);
      expect(find.textContaining('Server matni'), findsNothing);
      expect(find.byType(Dialog), findsNothing);
      expect(find.byType(SnackBar), findsNothing);
      expect(p.h.data.connectivity.state.online, isTrue);

      server.refusal = null;
      await tapKey(tester, 'seen-$uuid');
      expect(section, findsNothing);
      expect(server.presses, hasLength(2));
    });
  }

  testWidgets(
    'offline: no button; back online: there again, nothing was sent',
    (WidgetTester tester) async {
      start(offlineStore: await SyncStore.open(MemorySyncStorage()));
      final String uuid = server.paidOrder();
      server.ringing.add(uuid);
      await openQueue(tester);
      // Bounded: offline the till keeps something moving, and settling would run until its session ends
      Future<void> step() async {
        for (var i = 0; i < 5; i++) {
          await tester.pump(const Duration(milliseconds: 100));
        }
      }

      p.h.adapter.offline = true;
      p.h.data.shifts.current().ignore();
      await step();
      expect(p.h.data.offline!.active, isTrue);
      expect(section, findsNothing);
      p.h.adapter.offline = false;
      p.h.data.shifts.current().ignore();
      await step();
      expect(p.h.data.offline!.active, isFalse);
      await tester.tap(find.byTooltip('Yangilash'));
      await step();
      expect(button(uuid), findsOneWidget);
      expect(server.presses, isEmpty);
    },
  );

  testWidgets(
    'the connection is lost under the press: a quiet line, the till is not put offline by it',
    (WidgetTester tester) async {
      start();
      final String uuid = server.paidOrder();
      server.ringing.add(uuid);
      await openQueue(tester);
      final List<PosConnectivityState> seen = <PosConnectivityState>[];
      final StreamSubscription<PosConnectivityState> sub = p
          .h
          .data
          .connectivity
          .changes
          .listen(seen.add);
      addTearDown(sub.cancel);
      p.h.adapter.offline = true;
      await tester.tap(button(uuid));
      await tester.pump(const Duration(milliseconds: 50));
      p.h.adapter.offline = false;
      await tester.pumpAndSettle();
      expect(find.text(SeenTexts.uz.later), findsOneWidget);
      expect(seen.where((PosConnectivityState s) => !s.online), isEmpty);
    },
  );

  testWidgets('without orders.manage: nothing is offered', (
    WidgetTester tester,
  ) async {
    start();
    final String uuid = server.paidOrder();
    server.ringing.add(uuid);
    p.state.rolePermissions['cashier'] = <String>[
      for (final String e in p.state.rolePermissions['cashier']!)
        if (e != PosPermissions.ordersManage) e,
    ];
    await openQueue(tester);
    expect(find.byKey(ValueKey<String>('open-$uuid')), findsOneWidget);
    expect(section, findsNothing);
  });

  testWidgets('new orders keep their place: the paid ones come under them', (
    WidgetTester tester,
  ) async {
    start();
    final String paid = server.paidOrder();
    final String fresh = p.backend.seedOnlineOrder(emit: false);
    await openQueue(tester);
    final Offset before = tester.getCenter(
      find.byKey(ValueKey<String>('accept-$fresh')),
    );
    server.ringing.add(paid);
    await reread(tester);
    expect(section, findsOneWidget);
    expect(
      tester.getCenter(find.byKey(ValueKey<String>('accept-$fresh'))),
      before,
    );
  });

  for (final (String language, SeenTexts texts) in <(String, SeenTexts)>[
    ('uz', SeenTexts.uz),
    ('ru', SeenTexts.ru),
    ('en', SeenTexts.en),
  ]) {
    testWidgets('360 px, text twice as large, $language: nothing overflows', (
      WidgetTester tester,
    ) async {
      start();
      tester.view
        ..physicalSize = const Size(360, 640)
        ..devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final String uuid = server.paidOrder(minutesAgo: 75);
      final PosOpenOrder order = PosOpenOrder.fromJson(
        PosJson.of(<String, Object?>{
          'uuid': uuid,
          'short_code': 'ORD-AB12CD',
          'status': 'accepted',
          'channel': 'telegram',
          'version': 1,
          'subtotal': '1280000.00',
          'total_price': '1280000.00',
          'online': p.backend.onlineOrders.single,
          'awaits_seen': true,
        }),
      );
      await tester.pumpWidget(
        MaterialApp(
          theme: RzTheme.light(),
          home: MediaQuery(
            data: const MediaQueryData(
              size: Size(360, 640),
              textScaler: TextScaler.linear(2),
            ),
            child: Scaffold(
              body: SingleChildScrollView(
                child: UnseenPaidOrders(
                  orders: <PosOpenOrder>[order],
                  texts: texts,
                  busy: const <String>{},
                  later: <String>{uuid},
                  ageMinutes: (_) => 75,
                  onSeen: (_) {},
                ),
              ),
            ),
          ),
        ),
      );
      expect(tester.takeException(), isNull);
      expect(find.text(texts.seen), findsOneWidget);
      expect(find.text(texts.later), findsOneWidget);
    });
  }
}
