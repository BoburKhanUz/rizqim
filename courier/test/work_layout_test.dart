import 'dart:io';
import 'dart:ui' as ui;

import 'package:courier_data/testing.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/features/shift/routes.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';
import 'support/work.dart';

// Every work screen on a small phone with large text and on a usual one, light and dark, in the three languages:
// nothing overflows (a RenderFlex overflow fails the test) and the main button is on the screen without scrolling.
// COURIER_SHOTS=<folder> also writes a picture of every step in a readable font, for looking at; nothing is compared.

final String? _shots = Platform.environment['COURIER_SHOTS'];

/// A screen: what is on the server, then the way to it.
class _Scene {
  const _Scene(this.name, this.main, this.play, {this.shift = true});

  final String name;

  /// The key that must be visible at the end.
  final String main;
  final Future<void> Function(WidgetTester tester, PhoneWorld w) play;
  final bool shift;
}

Future<FakeDelivery> _opened(
  WidgetTester tester,
  PhoneWorld w, {
  String state = 'accepted',
  String confirmation = 'none',
  bool cash = true,
}) async {
  final FakeDelivery d = w.server.addDelivery(
    state: state,
    confirmation: confirmation,
    cash: cash,
  );
  await reread(tester, w);
  await tapKey(tester, 'orders-tile-${d.uuid}');
  return d;
}

Future<void> _failedOnTheWay(WidgetTester tester) async {
  await tapKey(tester, 'detail-less');
  await tapKey(tester, 'failed-reason-wrong_address');
  await tapKey(tester, 'failed-send');
  await tapKey(tester, 'failed-sure');
}

/// The keyboard of a small phone, opened on a field.
Future<void> _keyboard(WidgetTester tester, String key) async {
  tester.view.viewInsets = const FakeViewPadding(bottom: 260);
  addTearDown(tester.view.resetViewInsets);
  await tester.showKeyboard(byKey(key));
  await settle(tester);
  await tester.pump(const Duration(milliseconds: 500));
}

final List<_Scene> _scenes = <_Scene>[
  _Scene('shift_off_refused', 'shift-start', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    w.notifications.appEnabled = false;
    await lifecycle(t, toBackground);
    await lifecycle(t, toFront);
    await tapKey(t, 'nav-$shiftRoute');
  }, shift: false),
  _Scene('shift_on', 'shift-end', (WidgetTester t, PhoneWorld w) async {
    await tapKey(t, 'nav-$shiftRoute');
  }),
  _Scene('shift_waits', 'shift-continue', (WidgetTester t, PhoneWorld w) async {
    w.server.addDelivery();
    w.server.couriers[sardor]!.shift!['needs_reassign'] = true;
    w.server.markChanged();
    await reread(t, w);
    await tapKey(t, 'nav-$shiftRoute');
    w.server.offline = true;
    await tapKey(t, 'shift-continue');
  }),
  _Scene('shift_end_ask', 'shift-end-sure', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    await tapKey(t, 'nav-$shiftRoute');
    await tapKey(t, 'shift-end');
  }),
  _Scene(
    'orders_empty',
    'orders-history',
    (WidgetTester t, PhoneWorld w) async {},
  ),
  _Scene(
    'orders_no_shift',
    'orders-to-shift',
    (WidgetTester t, PhoneWorld w) async {},
    shift: false,
  ),
  _Scene('orders_list', 'nav-$shiftRoute', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    w.server
      ..addDelivery()
      ..addDelivery(state: 'at_customer')
      ..cancel(w.server.addDelivery(state: 'picked_up', cash: false).uuid);
    await reread(t, w);
    w.server.addDelivery(state: 'offered');
    await reread(t, w);
    await tapKey(t, 'offer-close');
  }),
  _Scene('offer', 'offer-accept', (WidgetTester t, PhoneWorld w) async {
    w.server.addDelivery(state: 'offered');
    await reread(t, w);
  }),
  _Scene('offer_last_seconds', 'offer-accept', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    w.server.addDelivery(state: 'offered', cash: false);
    await reread(t, w);
    await later(t, w, const Duration(seconds: 165));
  }),
  _Scene('offer_over', 'offer-over-close', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    w.server.addDelivery(state: 'offered');
    await reread(t, w);
    await later(t, w, const Duration(seconds: 181));
  }),
  _Scene('decline', 'decline-send', (WidgetTester t, PhoneWorld w) async {
    w.server.addDelivery(state: 'offered');
    await reread(t, w);
    await t.pump(const Duration(seconds: 1));
    await tapKey(t, 'offer-decline');
    await tapKey(t, 'decline-reason-other');
  }),
  _Scene('accepted', 'detail-main', (WidgetTester t, PhoneWorld w) async {
    await _opened(t, w);
  }),
  _Scene('on_the_way', 'detail-main', (WidgetTester t, PhoneWorld w) async {
    await _opened(t, w, state: 'picked_up', confirmation: 'code');
  }),
  _Scene('at_customer_offline', 'detail-main', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    await _opened(t, w, state: 'picked_up', cash: false);
    w.server.offline = true;
    await tapKey(t, 'detail-main');
  }),
  _Scene('refused_not_ready', 'detail-main', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    w.server.pickupRequiresReady = true;
    final FakeDelivery d = await _opened(t, w);
    d.ready = false;
    await tapKey(t, 'detail-main');
  }),
  _Scene('confirm_cash', 'confirm-yes', (WidgetTester t, PhoneWorld w) async {
    await _opened(t, w, state: 'at_customer');
    await tapKey(t, 'detail-main');
  }),
  _Scene('confirm_code_wrong', 'confirm-yes', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    await _opened(t, w, state: 'at_customer', confirmation: 'code');
    await tapKey(t, 'detail-main');
    await t.enterText(byKey('confirm-code'), '1111');
    await settle(t);
    await tapKey(t, 'confirm-yes');
  }),
  _Scene('confirm_code_keyboard', 'confirm-code', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    await _opened(t, w, state: 'at_customer', confirmation: 'code');
    await tapKey(t, 'detail-main');
    await _keyboard(t, 'confirm-code');
  }),
  _Scene('decline_keyboard', 'decline-note', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    w.server.addDelivery(state: 'offered');
    await reread(t, w);
    await t.pump(const Duration(seconds: 1));
    await tapKey(t, 'offer-decline');
    await tapKey(t, 'decline-reason-other');
    await _keyboard(t, 'decline-note');
  }),
  _Scene('fail_keyboard', 'failed-note', (WidgetTester t, PhoneWorld w) async {
    await _opened(t, w, state: 'at_customer');
    await tapKey(t, 'detail-less');
    await _keyboard(t, 'failed-note');
  }),
  _Scene('confirm_code_offline', 'confirm-yes', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    await _opened(
      t,
      w,
      state: 'at_customer',
      confirmation: 'code',
      cash: false,
    );
    w.server.offline = true;
    await reread(t, w);
    await tapKey(t, 'detail-main');
  }),
  _Scene('confirm_locked', 'confirm-call-store', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    final FakeDelivery d = await _opened(
      t,
      w,
      state: 'at_customer',
      confirmation: 'code',
    );
    d.codeAttemptsLeft = 1;
    await tapKey(t, 'detail-main');
    await t.enterText(byKey('confirm-code'), '1111');
    await settle(t);
    await tapKey(t, 'confirm-yes');
  }),
  _Scene('delivered', 'detail-main', (WidgetTester t, PhoneWorld w) async {
    await _opened(t, w, state: 'at_customer');
    w.server.offline = true;
    await tapKey(t, 'detail-main');
    await tapKey(t, 'confirm-yes');
  }),
  _Scene('fail_waiting', 'failed-send', (WidgetTester t, PhoneWorld w) async {
    await _opened(t, w, state: 'at_customer');
    await tapKey(t, 'detail-less');
    await tapKey(t, 'failed-reason-absent');
  }),
  _Scene('fail_ask', 'failed-sure', (WidgetTester t, PhoneWorld w) async {
    await _opened(t, w, state: 'picked_up');
    await tapKey(t, 'detail-less');
    await tapKey(t, 'failed-reason-wrong_address');
    await tapKey(t, 'failed-send');
  }),
  _Scene('failed_resolver', 'detail-main', (
    WidgetTester t,
    PhoneWorld w,
  ) async {
    w.server.override = (o) {
      if (!o.uri.path.endsWith('/courier/me')) return null;
      final Map<String, Object?> data = w.server.fixtures.data('courier.me');
      (data['courier']! as Map<Object?, Object?>)['permissions'] = <String>[
        'orders.assign_courier',
        'orders.cancel',
      ];
      return FakeResponse(200, <String, Object?>{
        'success': true,
        'message': 'OK',
        'data': data,
      });
    };
    w.store.refresh(unconditional: true).ignore();
    await settle(t);
    await _opened(t, w, state: 'picked_up');
    await _failedOnTheWay(t);
  }),
  _Scene('returned', 'detail-main', (WidgetTester t, PhoneWorld w) async {
    await _opened(t, w, state: 'picked_up');
    await _failedOnTheWay(t);
    await later(t, w, const Duration(minutes: 21));
    await tapKey(t, 'detail-main');
    await tapKey(t, 'return-sure');
  }),
  _Scene('canceled', 'detail-main', (WidgetTester t, PhoneWorld w) async {
    final FakeDelivery d = await _opened(t, w, state: 'picked_up');
    w.server.cancel(d.uuid);
    await reread(t, w);
  }),
  _Scene('take_over', 'detail-main', (WidgetTester t, PhoneWorld w) async {
    final FakeDelivery d = w.server.addDelivery(
      courierId: botir,
      state: 'picked_up',
    );
    w.server.reassign(d.uuid, sardor);
    await reread(t, w);
    await tapKey(t, 'orders-tile-${d.uuid}');
  }),
  _Scene('give_away', 'detail-main', (WidgetTester t, PhoneWorld w) async {
    final FakeDelivery d = await _opened(t, w, state: 'picked_up');
    w.server.reassign(d.uuid, botir);
    await reread(t, w);
  }),
  _Scene('gone', 'detail-main', (WidgetTester t, PhoneWorld w) async {
    final FakeDelivery d = await _opened(t, w);
    w.server.release(d.uuid);
    await reread(t, w);
  }),
  _Scene('history', 'orders-history', (WidgetTester t, PhoneWorld w) async {
    final FakeDelivery d = await _opened(t, w, state: 'at_customer');
    await tapKey(t, 'detail-main');
    await tapKey(t, 'confirm-yes');
    await tapKey(t, 'detail-main');
    await tapKey(t, 'orders-history');
    expect(byKey('history-${d.uuid}'), findsOneWidget);
    if (_shots != null) return;
    t.state<NavigatorState>(find.byType(Navigator)).pop();
    await settle(t);
  }),
];

Future<void> _fonts() async {
  final String fonts =
      '${Platform.environment['FLUTTER_ROOT'] ?? '/opt/flutter'}'
      '/bin/cache/artifacts/material_fonts';
  Future<ByteData> read(String f) async =>
      ByteData.sublistView(File('$fonts/$f').readAsBytesSync());
  final FontLoader roboto = FontLoader('Roboto');
  for (final String w in <String>['Regular', 'Medium', 'Bold', 'Black']) {
    roboto.addFont(read('Roboto-$w.ttf'));
  }
  await roboto.load();
  await (FontLoader(
    'MaterialIcons',
  )..addFont(read('MaterialIcons-Regular.otf'))).load();
}

/// Styles without a family (buttons, titles) fall back to the squares of the test font: a phone has its own font.
InlineSpan _readable(InlineSpan span) => span is! TextSpan
    ? span
    : TextSpan(
        text: span.text,
        style: span.style?.fontFamily == null
            ? (span.style ?? const TextStyle()).copyWith(fontFamily: 'Roboto')
            : span.style,
        children: <InlineSpan>[
          for (final InlineSpan s in span.children ?? const <InlineSpan>[])
            _readable(s),
        ],
      );

Future<void> _shoot(WidgetTester tester, String name) async {
  for (final RenderParagraph p
      in tester.allRenderObjects.whereType<RenderParagraph>().toList()) {
    p.text = _readable(p.text);
  }
  await tester.pump();
  final RenderView view = tester.binding.renderViews.first;
  // ignore: invalid_use_of_protected_member
  final OffsetLayer layer = view.layer! as OffsetLayer;
  await tester.runAsync(() async {
    final ui.Image image = await layer.toImage(view.paintBounds);
    final ByteData? png = await image.toByteData(
      format: ui.ImageByteFormat.png,
    );
    image.dispose();
    File('$_shots/$name.png')
      ..createSync(recursive: true)
      ..writeAsBytesSync(png!.buffer.asUint8List());
  });
}

void main() {
  setUpAll(() async {
    if (_shots != null) await _fonts();
  });
  setUp(() => SharedPreferences.setMockInitialValues(<String, Object>{}));

  for (final (String kind, Size size, double scale) in <(String, Size, double)>[
    ('small', const Size(360, 640), 1.3),
    ('usual', const Size(412, 860), 1),
  ]) {
    for (final (AppLanguage language, ThemeMode mode)
        in <(AppLanguage, ThemeMode)>[
          (AppLanguage.uz, ThemeMode.light),
          (AppLanguage.ru, ThemeMode.dark),
          (AppLanguage.en, ThemeMode.light),
        ]) {
      for (final _Scene scene in _scenes) {
        testWidgets('$kind ${language.code} ${mode.name} ${scene.name}', (
          WidgetTester tester,
        ) async {
          final PhoneWorld w = phone(shift: scene.shift, language: language);
          await work(tester, w, size: size, textScale: scale, themeMode: mode);
          await scene.play(tester, w);
          await tester.pump(const Duration(milliseconds: 700));
          expect(tester.takeException(), isNull);
          if (_shots != null) {
            await _shoot(tester, '${kind}_${language.code}_${scene.name}');
          } else {
            // Within reach without scrolling
            final Rect at = tester.getRect(byKey(scene.main));
            final Rect screen =
                Offset.zero &
                Size(
                  size.width,
                  size.height -
                      tester.view.viewInsets.bottom /
                          tester.view.devicePixelRatio,
                );
            expect(
              screen.contains(at.topLeft) &&
                  screen.contains(at.bottomRight - const Offset(1, 1)),
              isTrue,
              reason: '${scene.main} at $at',
            );
          }
          await closeApp(tester, w);
        });
      }
    }
  }
}
