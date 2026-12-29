import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';
import 'package:rizqim_cashier/src/features/banquets/banquet_event_page.dart';
import 'package:rizqim_cashier/src/shell/routes.dart';

import 'harness.dart';
import 'p22.dart';

/// To'lqin 5 (B) "Tadbirlar" testlari uchun: to'yxona formati (`banquet` moduli), soxta tadbirlar backend'i.
Map<String, Object?> toyxonaFormat({bool banquet = true}) => <String, Object?>{
  'profile': 'toyxona',
  'profile_label': "To'yxona",
  'mode': 'table',
  'first_screen': 'hall_map',
  'modules': <String>[
    'bookings',
    'service_charge',
    'kds',
    if (banquet) 'banquet',
  ],
  'locks': <String, Object?>{'service_charge_zero': false},
};

/// Kassa, smena ochiq ([shift]), tadbirlar yoqiq.
class BanquetTill {
  BanquetTill({bool shift = true, bool module = true, SyncStore? offlineStore})
    : p = P22(offlineStore: offlineStore) {
    p.state.format = toyxonaFormat(banquet: module);
    if (shift) p.state.openShift();
    b = p.backend.useBanquets();
  }

  final P22 p;
  late final FakeBanquetBackend b;

  /// Bo'nak, qaytarish va sotuv cheklari matni.
  List<String> get receipts => p.receipts;

  List<Map<String, Object?>> rows(String uuid) => b.rows[uuid]!;

  /// The next POST to [path] whose body holds [body] is done by the server; its answer never reaches the till.
  void loseAnswer(String path, String body) {
    bool lose = true;
    p.h.adapter.respond = (RequestOptions o) {
      if (!lose ||
          o.method != 'POST' ||
          !o.uri.path.endsWith(path) ||
          !'${o.data}'.contains(body)) {
        return null;
      }
      lose = false;
      p.state.handle(
        o.method,
        o.uri.path,
        o.uri.queryParameters,
        o.data,
        (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
        idempotencyKey: o.headers['Idempotency-Key'] as String?,
      );
      throw DioException.connectionError(requestOptions: o, reason: 'lost');
    };
  }

  /// A server of before [field]: its answers to a POST to [path] do not carry it.
  void withoutField(String path, String field) {
    p.h.adapter.respond = (RequestOptions o) {
      if (o.method != 'POST' || !o.uri.path.endsWith(path)) return null;
      final FakeResponse r = p.state.handle(
        o.method,
        o.uri.path,
        o.uri.queryParameters,
        o.data,
        (o.headers['Authorization'] as String?)?.replaceFirst('Bearer ', ''),
        idempotencyKey: o.headers['Idempotency-Key'] as String?,
      );
      final Map<String, Object?> body = r.body! as Map<String, Object?>;
      return FakeResponse(r.status, <String, Object?>{
        ...body,
        'data': <String, Object?>{...body['data']! as Map<String, Object?>}
          ..remove(field),
      });
    };
  }

  /// The last two POSTs to [path] are one request: the same key and the same body.
  void expectSentAgain(String path) {
    final List<RequestOptions> sent = p.h.adapter.to('POST', path).toList();
    final RequestOptions a = sent[sent.length - 2];
    final RequestOptions b = sent.last;
    expect(b.headers['Idempotency-Key'], a.headers['Idempotency-Key']);
    expect('${b.data}', '${a.data}');
  }

  /// An event of today that 40 000 000 was paid for in cash and that costs 32 500 000: 7 500 000 to give back.
  Future<String> seedOverpaid(WidgetTester tester) async {
    final String a = b.seedEvent(date: '2026-10-22', status: 'confirmed');
    for (final Map<String, Object?> r in rows(a).skip(1).toList()) {
      await settle(
        tester,
        p.h.data.banquetPayments.pay(
          a,
          '${r['uuid']}',
          const PosBanquetPayInput(tender: PosTender.cash),
        ),
      );
    }
    b.events[a]!
      ..['guests_guaranteed'] = 150
      ..['guests_minimum'] = 150;
    return a;
  }

  /// The day's cash was collected (or put in): the drawer should hold [som] now.
  void leaveInDrawer(int som) {
    final int more = som - p.backend.expectedCash ~/ 100;
    p.backend.movements.add(<String, Object?>{
      'shift_uuid': p.state.shift!['uuid'],
      'type': more < 0 ? 'cash_out' : 'cash_in',
      'category': more < 0 ? 'collection' : 'other',
      'amount': '${more.abs()}.00',
    });
    expect(p.backend.expectedCash, som * 100);
  }
}

/// "Tadbirlar" bo'limini ochadi (planshet: chap panel, telefon: pastki panel).
Future<void> openBanquets(WidgetTester tester) async {
  final Finder rail = find.byType(NavigationRail);
  final Finder bar = find.byType(NavigationBar);
  final Finder where = rail.evaluate().isNotEmpty ? rail : bar;
  await tester.tap(
    find.descendant(of: where, matching: find.text('Tadbirlar')),
  );
  await tester.pumpAndSettle();
}

/// Kassir (yoki [name]) kiradi, "Tadbirlar" ochiq.
Future<void> pumpBanquets(
  WidgetTester tester,
  BanquetTill t, {
  String name = 'Kamola Karimova',
  Size size = const Size(1280, 800),
}) async {
  await pumpHome(tester, t.p.h, name: name, size: size);
  await openBanquets(tester);
}

/// Tadbir kartasini ochadi: taqvimda ko'rinsa — bosib, aks holda (14 kundan keyin) to'g'ridan-to'g'ri.
Future<void> openEvent(WidgetTester tester, String uuid) async {
  final Finder tile = find.byKey(ValueKey<String>('banquet-$uuid'));
  if (tile.evaluate().isNotEmpty) {
    await tapKey(tester, 'banquet-$uuid');
    return;
  }
  final Finder rail = find.byType(NavigationRail);
  final BuildContext context = tester.element(
    rail.evaluate().isNotEmpty ? rail : find.byType(NavigationBar),
  );
  CashierRoutes.push<void>(context, BanquetEventPage(uuid: uuid)).ignore();
  await tester.pumpAndSettle();
}
