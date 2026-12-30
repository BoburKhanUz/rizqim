import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_data/testing.dart';

import 'support/counter.dart';
import 'support/harness.dart';
import 'support/look.dart';
import 'support/order_helpers.dart';
import 'support/p22.dart';
import 'support/wave4.dart' show pickTender;

/// Pictures of the main till screens with a real-looking menu, long names and large sums, in the real Roboto font.
/// Only with `LOOK_SHOTS=<folder>`; `LOOK_SIZES=t,s,p` picks the sizes (1280×800, 1024×600, 390×844), `LOOK_DARK=1` the dark
/// theme:
///   LOOK_SHOTS=/tmp/look flutter test --update-goldens test/look_shots_test.dart
void main() {
  final String? out = Platform.environment['LOOK_SHOTS'];
  final Set<String> only = (Platform.environment['LOOK_SIZES'] ?? 't,s,p')
      .split(',')
      .toSet();
  const Map<String, Size> sizes = <String, Size>{
    't': Size(1280, 800),
    's': Size(1024, 600),
    'p': Size(390, 844),
  };

  setUpAll(() async {
    if (out == null) return;
    final String fonts =
        '${Platform.environment['FLUTTER_ROOT'] ?? '/opt/flutter'}/bin/cache/artifacts/material_fonts';
    Future<ByteData> read(String f) => Future<ByteData>.value(
      ByteData.sublistView(File('$fonts/$f').readAsBytesSync()),
    );
    final FontLoader roboto = FontLoader('Roboto');
    for (final String w in <String>['Regular', 'Medium', 'Bold', 'Black']) {
      roboto.addFont(read('Roboto-$w.ttf'));
    }
    await roboto.load();
    await (FontLoader(
      'MaterialIcons',
    )..addFont(read('MaterialIcons-Regular.otf'))).load();
  });

  // Labels whose style has no family (component themes, RzButton) would draw in the test font: Roboto for them
  Future<void> shot(WidgetTester tester, String name) async {
    for (final RenderParagraph r in tester.renderObjectList<RenderParagraph>(
      find.byType(RichText, skipOffstage: false),
    )) {
      if (r.text.style?.fontFamily != null) continue;
      r.text = TextSpan(
        style: const TextStyle(fontFamily: 'Roboto'),
        children: <InlineSpan>[r.text],
      );
    }
    await tester.pump();
    await expectLater(
      find.byType(MaterialApp),
      matchesGoldenFile(Uri.file('$out/$name.png')),
    );
  }

  /// One scene in every size.
  void scene(
    String name,
    Future<void> Function(
      WidgetTester tester,
      Size size,
      Future<void> Function([String part]) shot,
    )
    body,
  ) {
    for (final MapEntry<String, Size> s in sizes.entries) {
      if (!only.contains(s.key)) continue;
      testWidgets('$name ${s.key}', (WidgetTester tester) async {
        // The wide test font overflows before [shot] puts Roboto in: the picture shows the faults that are real
        final void Function(FlutterErrorDetails)? report = FlutterError.onError;
        FlutterError.onError = (FlutterErrorDetails d) {
          if (!d.toString().contains('overflowed')) report?.call(d);
        };
        if (Platform.environment['LOOK_DARK'] != null) {
          tester.platformDispatcher.platformBrightnessTestValue =
              Brightness.dark;
          addTearDown(
            tester.platformDispatcher.clearPlatformBrightnessTestValue,
          );
        }
        try {
          await body(
            tester,
            s.value,
            ([String part = '']) => shot(tester, '$name$part-${s.key}'),
          );
        } finally {
          FlutterError.onError = report;
        }
      }, skip: out == null);
    }
  }

  scene('01-pairing', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    await pumpCashier(tester, p.h, size: size);
    await shot();
  });

  scene('02-signin', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    p.state.staff.add(<String, Object?>{
      'id': 5,
      'name': 'Muhammadyusuf Abdurahmonov',
      'role': 'cashier',
      'staff_code': '1005',
    });
    await pumpPaired(tester, p.h, size: size);
    await shot();
    await tester.tap(find.text('Kamola Karimova'));
    await tester.pumpAndSettle();
    await typePin(tester, '1111');
    await shot('b');
  });

  scene('03-shift-open', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till(shift: false);
    await pumpHome(tester, p.h, size: size);
    await section(tester, 'Smena');
    await enter(tester, 'opening-cash', '500000');
    await shot();
  });

  scene('04-floor', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    await shot();
    await tester.tap(find.text('4-xona').first);
    await tester.pumpAndSettle();
    await shot('b');
  });

  scene('05-order', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    await openOrder(tester, p.state.orders.keys.first);
    await reach(tester, menuTile(102));
    await reach(tester, menuTile(105));
    await shot();
    if (size.width < 900) {
      await tester.tap(find.textContaining('Buyurtma (').first);
      await tester.pumpAndSettle();
      await shot('b');
    }
  });

  scene('06-billing', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    await openBill(tester, p.state.orders.keys.first);
    await shot();
    await tapText(tester, "Teng bo'lish");
    await shot('b');
    await tapButton(tester, 'Schyot tuzish');
    await shot('c');
  });

  scene('07-pay', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    await openBill(tester, p.state.orders.keys.first);
    await tapButton(tester, 'Schyot tuzish');
    await shot('-bill');
    await reach(tester, find.textContaining("To'lash: "));
    await shot('-cash');
    await enter(tester, 'tender-given', '6000000');
    await shot('-given');
    await pickTender(tester, 'Karta');
    await shot('-card');
    await pickTender(tester, 'QR');
    await shot('-qr');
    await pickTender(tester, 'Nasiya');
    await shot('-credit');
  });

  scene('08-paid', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    final String uuid = p.state.orders.keys.elementAt(1);
    await openBill(tester, uuid);
    await tapText(tester, "Teng bo'lish");
    await tapButton(tester, 'Schyot tuzish');
    await reach(tester, find.textContaining("To'lash: "));
    await enter(tester, 'tender-given', '100000');
    await tapKey(tester, 'payment-submit');
    await shot();
  });

  scene('22-closed', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    await openBill(tester, p.state.orders.keys.first);
    await tapButton(tester, 'Schyot tuzish');
    await reach(tester, find.textContaining("To'lash: "));
    await enter(tester, 'tender-given', '5000000');
    await tapKey(tester, 'payment-submit');
    await shot();
  });

  scene('09-refund', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size, name: 'Malika Rahimova');
    final String uuid = p.state.orders.keys.first;
    await openBill(tester, uuid);
    await tapButton(tester, 'Schyot tuzish');
    await reach(tester, find.textContaining("To'lash: "));
    await tapKey(tester, 'payment-submit');
    await tester.pumpAndSettle();
    final NavigatorState nav = tester.state(find.byType(Navigator).first);
    nav.popUntil((Route<Object?> r) => r.isFirst);
    await tester.pumpAndSettle();
    await openBill(tester, uuid);
    await shot();
    await tapText(tester, 'Pulni qaytarish');
    await shot('b');
  });

  scene('10-shift', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    await section(tester, 'Smena');
    await shot();
    await tapText(tester, 'Chiqim', contains: true);
    await shot('-out');
    await tapText(tester, 'Bekor qilish');
    await reach(tester, find.byKey(const ValueKey<String>('x-report')));
    await shot('-x');
  });

  scene('11-zclose', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    await pumpHome(tester, p.h, size: size);
    await section(tester, 'Smena');
    await reach(tester, find.textContaining('Smenani yopish'));
    await shot();
  });

  scene('12-queue', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    p.backend.seedDemo();
    p.backend.seedOnlineOrder(
      channel: 'mobile',
      type: 'delivery',
      minutesAgo: 14,
      customer: 'Muhammadyusuf Abdurahmonov',
      items: const <(String, String, String)>[
        ("Qo'y go'shtidan qozon kabob (katta porsiya)", '12', '1140000.00'),
        ('Osh (Choyxona oshi)', '3.5 kg (guruch)', '420000.00'),
        ('Choy (Choynak)', '6', '30000.00'),
      ],
      emit: false,
    );
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    await section(tester, 'Navbat');
    await shot();
  });

  scene('13-bookings', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    p.backend.seedDemo();
    await pumpHome(tester, p.h, size: size);
    await section(tester, 'Bronlar');
    await shot();
  });

  scene('14-accounts', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    p.backend.seedDemo();
    await pumpHome(tester, p.h, size: size);
    await section(tester, 'Nasiya');
    await shot();
    await tapText(tester, 'Jamshid aka');
    await shot('b');
  });

  scene('15-settings', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    await pumpHome(tester, p.h, size: size);
    await section(tester, 'Sozlamalar');
    await shot();
  });

  scene('16-offline', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    FakeSyncBackend(p.state);
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    p.h.adapter.offline = true;
    await drive(tester, p.h.data.floor.load());
    await shot();
    await openPlace(tester, '1-xona');
    await tester.tap(menuTile(1));
    await tester.pumpAndSettle();
    await shot('b');
    // Back online: no timer is left behind
    p.h.adapter.offline = false;
    await drive(tester, p.h.data.offline!.syncNow());
    await tester.pump(const Duration(seconds: 61));
    await tester.pumpAndSettle();
  });

  scene('17-update', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    p.h.services.releases = PosReleaseRepository(
      fetch: () async => PosAppRelease(
        state: PosReleaseState.of('update_required'),
        current: '0.1.0+1',
        latest: '0.2.0+5',
        minimum: '0.2.0+5',
        url: 'https://pos.rizqim.uz/files/cashier/android/rizqim-cashier-0.2.0.apk',
        notes: 'Yangi hisobotlar.',
      ),
    );
    await p.h.services.releases!.refresh();
    await pumpHome(tester, p.h, size: size);
    await shot();
    await tester.tap(
      find.byKey(const ValueKey<String>('update-notice-continue')),
    );
    await tester.pumpAndSettle();
    await shot('b');
  });

  scene('18-counter', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till(counter: true);
    await pumpHome(tester, p.h, size: size);
    await shot('-empty');
    for (final int id in <int>[1, 2, 102, 103, 103, 104, 105]) {
      for (var i = 0; i < 40 && menuTile(id).evaluate().isEmpty; i++) {
        await tester.drag(find.byType(GridView), const Offset(0, -90));
        await tester.pumpAndSettle();
      }
      await tester.ensureVisible(menuTile(id));
      await tester.pumpAndSettle();
      await tester.tap(menuTile(id));
      await tester.pumpAndSettle();
    }
    await shot();
    final Finder bar = find.byKey(const ValueKey<String>('cart-bar'));
    if (bar.evaluate().isNotEmpty) {
      await tester.tap(bar);
      await tester.pumpAndSettle();
      await shot('-cart');
    }
    final Finder sheet = find.byKey(
      const ValueKey<String>('counter-pay-sheet'),
    );
    await tester.tap(
      sheet.evaluate().isEmpty
          ? find.byKey(const ValueKey<String>('counter-pay'))
          : sheet,
    );
    await tester.pumpAndSettle();
    await shot('-pay');
    await enter(tester, 'tender-given', '400000');
    await tapKey(tester, 'payment-submit');
    await shot('-paid');
  });

  scene('19-approval', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    await openOrder(tester, p.state.orders.keys.first);
    if (size.width < 900) {
      await tester.tap(find.textContaining('Buyurtma (').first);
      await tester.pumpAndSettle();
    }
    final int id = items(p.state.orders.values.first).first['id']! as int;
    await tapKey(tester, 'item-$id');
    await shot('-line');
    await tapButton(tester, "O'chirish");
    await shot();
  });

  scene('20-old-receipt', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    await pumpHome(tester, p.h, size: size);
    await section(tester, 'Smena');
    await openOldReceipt(tester);
    await shot();
  });

  scene('21-order-error', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    busyHall(p);
    await pumpHome(tester, p.h, size: size);
    p.state.failPaths['/pos/orders/'] = 500;
    await openOrder(tester, p.state.orders.keys.first);
    await shot();
  });

  scene('22-refused-receipt', (WidgetTester tester, Size size, shot) async {
    final P22 p = await till();
    p.backend
      ..refusedWaysOut = true
      ..fiscalMode = FakeFiscalMode.refused;
    await pumpHome(tester, p.h, size: size);
    final String uuid = p.state.seedOrder(tableId: 2, guests: 4, lines: big);
    final PosOrder order = await settle(tester, p.h.data.orders.get(uuid));
    final PosBill bill = (await settle(
      tester,
      p.h.data.billing.createBills(uuid, version: order.version),
    )).bills.single;
    await settle(
      tester,
      p.h.data.billing.pay(
        bill.uuid,
        tenders: <PosTenderInput>[PosTenderInput.cash(bill.total)],
      ),
    );
    await section(tester, 'Navbat');
    await shot('-queue');
    await tapKey(tester, 'fiscal-manual-${bill.uuid}');
    await enter(tester, 'fiscal-manual-terminal', 'EP000000000777');
    await enter(tester, 'fiscal-manual-number', '118');
    await enter(tester, 'fiscal-manual-time', '12:35');
    await tapText(tester, "Internet yo'q edi");
    await shot('-mark');
    await tapButton(tester, 'Bekor qilish');
    await tapKey(tester, 'fiscal-refund-${bill.uuid}');
    await shot('-refund');
    await tapButton(tester, 'Bekor qilish');
    await section(tester, 'Smena');
    await tester.scrollUntilVisible(
      find.byKey(const ValueKey<String>('z-open')),
      200,
      scrollable: find.byType(Scrollable).last,
    );
    await tapKey(tester, 'z-open');
    await enter(tester, 'denom-50000', '2');
    await tapKey(tester, 'z-close');
    await shot('-shift');
  });
}
