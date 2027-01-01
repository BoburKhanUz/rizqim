import 'dart:async';

import 'package:dio/dio.dart' show RequestOptions;
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart' show MemoryKeyValueStore;
import 'package:rizqim_partner/src/features/stock/photos/photo_shrink.dart';
import 'package:rizqim_partner/src/features/stock/photos/photo_source.dart';
import 'package:rizqim_partner/src/features/stock/photos/photo_tray.dart';
import 'package:rizqim_partner/src/shell/notice.dart';
import 'package:rizqim_ui/rizqim_ui.dart' show EmptyState;

import 'support/fake_photos.dart';
import 'support/shell_harness.dart';
import 'support/shell_scenes.dart';
import 'support/stock_scenes.dart';

const Key _tab = Key('nav-/stock');

Finder _key(String key) => find.byKey(Key(key));

int _receipts(ShellWorld w) => w.server.stockPhotos.receipts.length;

List<RequestOptions> _applied(ShellWorld w) => w.server.requestsTo('/apply');

bool _focused(WidgetTester t, String key) => t
    .state<EditableTextState>(
      find.descendant(of: _key(key), matching: find.byType(EditableText)),
    )
    .widget
    .focusNode
    .hasFocus;

/// The keys the photos were sent with.
List<String> _starts(ShellWorld w) => <String>[
  for (final RequestOptions o in w.server.requests)
    if (o.method == 'POST' && o.path.endsWith('/stock/imports'))
      '${o.headers['Idempotency-Key']}',
];

/// What happens to the next photos on their way, once the gate is open.
Completer<void> _onStart(ShellWorld w, FaultKind kind) {
  final Completer<void> gate = Completer<void>();
  w.server.faults.add(
    FakeFault(
      path: RegExp(r'/stock/imports$'),
      method: 'POST',
      kind: kind,
      status: 422,
      gate: gate,
    ),
  );
  return gate;
}

/// The photos of the page are sent, the page is left, and they do not go through.
Future<void> _failLeft(WidgetTester t, ShellWorld w, FaultKind kind) async {
  final Completer<void> gate = _onStart(w, kind);
  await tapKey(t, 'papers-read');
  await _back(t);
  gate.complete();
  await settle(t);
}

/// With the phone's own button.
Future<void> _back(WidgetTester t) async {
  await t.binding.handlePopRoute();
  await settle(t);
}

/// Above the keyboard, and not under the bar with the button.
void _inSight(WidgetTester t, Finder what, {required double above}) {
  final Rect r = t.getRect(what);
  expect(r.top, greaterThanOrEqualTo(56), reason: '$what is scrolled away');
  expect(r.bottom, lessThanOrEqualTo(above), reason: '$what is covered');
}

void main() {
  group('the section', () {
    testWidgets('is there with the feature and the permission', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openApp(t, w, signedIn: 31);
      expect(find.byKey(_tab), findsOneWidget);
      // Between the stop list and the day
      final List<double> at = <double>[
        for (final String r in const <String>['/stoplist', '/stock', '/today'])
          t.getCenter(_key('nav-$r')).dx,
      ];
      expect(at, <double>[...at]..sort());
      await closeApp(t, w);
    });

    testWidgets('is not there without one of them, or when nobody knows', (
      t,
    ) async {
      for (final void Function(ShellWorld w) without
          in <void Function(ShellWorld w)>[
            (ShellWorld w) => w.server.stores[7]!.stockPhoto = false,
            (ShellWorld w) =>
                w.server.staff[31]!.permissions.remove('stock.manage'),
            (ShellWorld w) => w.server.fault(
              '/features',
              kind: FaultKind.status,
              status: 404,
              times: -1,
            ),
            (ShellWorld w) => w.server.fault('/features', times: -1),
          ]) {
        final ShellWorld w = ShellWorld();
        stockOn(w);
        without(w);
        await openApp(t, w, signedIn: 31);
        expect(find.byKey(_tab), findsNothing);
        expect(find.byType(NavigationDestination), findsNWidgets(3));
        expect(w.server.requestsTo('/owner/stock'), isEmpty);
        await closeApp(t, w);
      }
    });

    testWidgets('comes and goes while the app is open', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stores[7]!.stockPhoto = false;
      await openApp(t, w, signedIn: 31);
      w.server.stores[7]!.stockPhoto = true;
      await read(t, w);
      await tapKey(t, 'nav-/stock');
      expect(_key('stock-take'), findsOneWidget);

      await readPaper(t, w);
      w.server.stores[7]!.stockPhoto = false;
      await read(t, w);
      // The list that was open says so, and under it is a section that is there
      expect(
        find.text('Kirimni rasmdan kiritish hozircha ochilmagan'),
        findsOneWidget,
      );
      await goBack(t);
      expect(find.byKey(_tab), findsNothing);
      expect(find.text('Buyurtmalar'), findsWidgets);
      // It comes back: nobody is pulled away from where they are now
      w.server.stores[7]!.stockPhoto = true;
      await read(t, w);
      expect(find.byKey(_tab), findsOneWidget);
      expect(
        t.widget<NavigationBar>(find.byType(NavigationBar)).selectedIndex,
        0,
      );
      expect(t.takeException(), isNull);
      await closeApp(t, w);
    });

    testWidgets('asks for the branch, and keeps to it', (t) async {
      final ShellWorld w = ShellWorld();
      w.server.addBranch(id: 13, name: 'Yunusobod');
      stockOn(w);
      await openStock(t, w, bigLook, 30);
      expect(_key('stock-take'), findsNothing);
      await tapKey(t, 'stock-branch-13');
      await readPaper(t, w);
      expect(find.textContaining('Yunusobod'), findsWidgets);
      await tapKey(t, 'check-main');
      expect(w.server.stockPhotos.receipts.single['branch_id'], 13);
      expect(_key('stock-done'), findsOneWidget);

      w.data.session.selectBranch(12);
      await settle(t);
      expect(_key('stock-done'), findsNothing);
      expect(find.textContaining('3 426 000'), findsNothing);
      await closeApp(t, w);
    });

    testWidgets('an unfinished list of one branch is not shown in another', (
      t,
    ) async {
      final ShellWorld w = ShellWorld();
      w.server.addBranch(id: 13, name: 'Yunusobod');
      stockOn(w);
      await openStock(t, w, bigLook, 30);
      await tapKey(t, 'stock-branch-13');
      await readPaper(t, w);
      await goBack(t);
      expect(
        find.text('7 ta masalliq omborga kirishni kutmoqda'),
        findsOneWidget,
      );
      w.data.session.selectBranch(12);
      await settle(t);
      expect(_key('stock-open'), findsNothing);
      await closeApp(t, w);
    });
  });

  testWidgets('photo, list, one press: told once, on top of the receipts', (
    t,
  ) async {
    final ShellWorld w = ShellWorld();
    stockOn(w);
    await openStock(t, w);
    await readPaper(t, w);
    expect(w.photos.asked, <String>['camera']);
    expect(w.tray.state, isNull);
    await tapKey(t, 'check-main');
    expect(_key('stock-done'), findsOneWidget);
    expect(find.text('7 ta masalliq omborga kirdi'), findsOneWidget);
    expect(
      _key('receipt-${w.server.stockPhotos.receipts.single['uuid']}'),
      findsOneWidget,
    );
    await tapKey(t, 'nav-/today');
    await tapKey(t, 'nav-/stock');
    expect(_key('stock-done'), findsNothing);
    expect(_key('stock-open'), findsNothing);
    expect(_receipts(w), 1);
    await closeApp(t, w);
  });

  group('photos', () {
    testWidgets('left without one: nothing opens, nothing is kept', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.photos.next.add(<FakePickedPhoto>[]);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      expect(_key('papers-read'), findsNothing);
      expect(w.tray.state, isNull);
      await closeApp(t, w);
    });

    testWidgets('four at most, one can be removed, one is not a photo', (
      t,
    ) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.photos.next.addAll(<List<FakePickedPhoto>>[
        <FakePickedPhoto>[FakePickedPhoto(1), FakePickedPhoto.bad()],
        <FakePickedPhoto>[for (int n = 2; n < 7; n++) FakePickedPhoto(n)],
      ]);
      await openStock(t, w);
      await tapKey(t, 'stock-choose');
      expect(find.textContaining('Rasm ochilmadi'), findsOneWidget);
      await tapKey(t, 'papers-add');
      expect(find.textContaining("ko'pi bilan 4 ta rasm"), findsOneWidget);
      expect(_key('papers-add'), findsNothing);
      await tapKey(t, 'paper-remove-4');
      expect(_key('papers-add'), findsOneWidget);
      expect(w.tray.state!.pages, hasLength(3));
      // No copy of any of them stays on the phone
      expect(w.photos.given.every((FakePickedPhoto p) => p.gone), isTrue);
      // Left: they wait in the section, and no wrong press throws them away
      await _back(t);
      expect(find.text('Rasmlar yuborilmadi.'), findsOneWidget);
      expect(_key('stock-take'), findsNothing);
      expect(_key('stock-choose'), findsNothing);
      await tapKey(t, 'stock-paper-drop');
      await tapKey(t, 'sure-no');
      expect(w.tray.state!.pages, hasLength(3));
      await tapKey(t, 'stock-paper-drop');
      await tapKey(t, 'sure-yes');
      expect(_key('stock-paper'), findsNothing);
      expect(_key('stock-take'), findsOneWidget);
      expect(w.tray.state, isNull);
      await closeApp(t, w);
    });

    testWidgets('one is made ready after another: no other is asked for '
        'meanwhile, and it goes on when the page is left', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      final Completer<void> ready = Completer<void>();
      final List<FakePickedPhoto> three = <FakePickedPhoto>[
        for (int n = 1; n < 4; n++) FakePickedPhoto(n)..wait = ready.future,
      ];
      w.photos.next.add(three);
      await openStock(t, w);
      await tapKey(t, 'stock-choose');
      await tapKey(t, 'papers-add');
      expect(w.photos.asked, <String>['gallery:4']);
      await tapKey(t, 'paper-remove-1');
      await tapKey(t, 'papers-add');
      expect(w.photos.asked, <String>['gallery:4']);
      await goBack(t);
      ready.complete();
      await settle(t);
      expect(
        <bool>[for (final FakePickedPhoto p in three) p.gone],
        <bool>[
          true, true, true, //
        ],
      );
      expect(w.tray.state!.pages, hasLength(2));
      await tapKey(t, 'stock-paper');
      expect(_key('paper-remove-2'), findsOneWidget);
      expect(_key('paper-remove-3'), findsNothing);
      await tapKey(t, 'paper-remove-2');
      await tapKey(t, 'paper-remove-1');
      // Nothing of it is left
      await _back(t);
      expect(_key('stock-paper'), findsNothing);
      expect(w.tray.state, isNull);
      await closeApp(t, w);
    });

    testWidgets('the only one cannot be opened, and its page is left before '
        'that is known: nothing waits', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      final Completer<void> ready = Completer<void>();
      w.photos.next.add(<FakePickedPhoto>[
        FakePickedPhoto.bad()..wait = ready.future,
      ]);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      await _back(t);
      expect(_key('stock-paper'), findsOneWidget);
      ready.complete();
      await settle(t);
      expect(_key('stock-paper'), findsNothing);
      await tapKey(t, 'stock-take');
      await tapKey(t, 'papers-read');
      await untilRead(t);
      expect(_key('check-main'), findsOneWidget);
      await closeApp(t, w);
    });

    testWidgets('on their way: said, one can go back, and there is no second '
        'paper meanwhile', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      for (final bool arrives in const <bool>[false, true]) {
        final Completer<void> gate = _onStart(
          w,
          arrives ? FaultKind.slow : FaultKind.noAnswer,
        );
        await tapKey(t, 'papers-read');
        expect(
          find.textContaining('Orqaga qaytsangiz ham yuborish davom etadi'),
          findsOneWidget,
        );
        await _back(t);
        expect(find.text('Rasmlar yuborilmoqda.'), findsOneWidget);
        for (final String other in const <String>[
          'stock-take',
          'stock-choose',
          'stock-paper-drop',
        ]) {
          expect(_key(other), findsNothing);
        }
        // Its page shows the same
        await tapKey(t, 'stock-paper');
        expect(find.textContaining('Rasmlar yuborilmoqda.'), findsOneWidget);
        await _back(t);
        expect(w.tray.state!.pages, hasLength(1));
        gate.complete();
        await settle(t);
        if (arrives) break;
        // Not lost without a word, and nobody knows whether they arrived
        expect(
          find.textContaining("Rasmlar yetib borgani noma'lum."),
          findsOneWidget,
        );
        expect(find.byType(SnackBar), findsNothing);
        await tapKey(t, 'stock-paper');
        expect(_key('paper-remove-1'), findsOneWidget);
      }
      expect(w.tray.state, isNull);
      expect(_key('stock-paper'), findsNothing);
      expect(_key('stock-open'), findsOneWidget);
      expect(_key('stock-take'), findsOneWidget);
      expect(_starts(w).toSet(), hasLength(1));
      await closeApp(t, w);
    });

    testWidgets('an answer that is lost: the line goes as soon as their import '
        'is seen', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      await _failLeft(t, w, FaultKind.lostAnswer);
      expect(_key('stock-paper'), findsNothing);
      expect(w.tray.state, isNull);
      await tapKey(t, 'stock-open');
      await untilRead(t);
      await tapKey(t, 'check-main');
      expect(_key('stock-done'), findsOneWidget);
      expect(_key('stock-paper'), findsNothing);
      expect(_receipts(w), 1);
      await closeApp(t, w);
    });

    testWidgets('an answer that is lost, and the import is thrown away on '
        'another phone: the same photos are sent again', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      // What is open is asked before they go, and after the lost answer
      final Completer<void> gate = _onStart(w, FaultKind.lostAnswer);
      await tapKey(t, 'papers-read');
      await _back(t);
      w.server.faults.add(
        FakeFault(path: '/imports/open', kind: FaultKind.noAnswer),
      );
      gate.complete();
      await settle(t);
      expect(
        find.textContaining("Rasmlar yetib borgani noma'lum."),
        findsOneWidget,
      );
      final int old = w.server.stockPhotos.openOf(31, 12)!;
      unawaited(w.data.api.discardStockImport(old));
      await settle(t);
      await tapKey(t, 'stock-paper');
      await tapKey(t, 'papers-read');
      await untilRead(t);
      expect(_key('check-main'), findsOneWidget);
      expect(w.server.stockPhotos.openOf(31, 12), isNot(old));
      expect(_starts(w).toSet(), hasLength(2));
      expect(w.tray.state, isNull);
      await closeApp(t, w);
    });

    testWidgets('thrown away, they leave nothing to the next paper', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      await _failLeft(t, w, FaultKind.noAnswer);
      await tapKey(t, 'stock-paper-drop');
      await tapKey(t, 'sure-yes');
      await tapKey(t, 'stock-take');
      await tapKey(t, 'papers-read');
      await untilRead(t);
      expect(_starts(w).toSet(), hasLength(2));
      await closeApp(t, w);
    });

    testWidgets('an import that is being corrected stays, whatever waits '
        'beside it', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(invoiceAsking());
      await openStock(t, w);
      await readPaper(t, w);
      final int open = deskOf(w).current!.id;
      await goBack(t);
      await tapKey(t, 'stock-take');
      await tapKey(t, 'papers-read');
      await tapKey(t, 'other-open');
      final String field = fieldOf(rowOf(w, 'Un (oliy nav)'), OpenPlace.each);
      await typeIn(t, field, '50');
      await untilRead(t);
      expect(deskOf(w).current!.id, open);
      await goBack(t);
      // The other paper was not thrown away for it
      expect(_key('stock-open'), findsOneWidget);
      expect(_key('stock-paper'), findsOneWidget);
      expect(w.tray.state!.pages, hasLength(1));
      await tapKey(t, 'stock-open');
      expect(
        find.descendant(of: _key(field), matching: find.text('50')),
        findsOneWidget,
      );
      await closeApp(t, w);
    });

    testWidgets('after a failed try the same photos go as the same request, '
        'other photos as another one', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      for (int i = 0; i < 2; i++) {
        _onStart(w, FaultKind.noAnswer).complete();
        await tapKey(t, 'papers-read');
      }
      await tapKey(t, 'papers-add');
      await tapKey(t, 'papers-read');
      await untilRead(t);
      final List<String> keys = _starts(w);
      expect(keys, hasLength(3));
      expect(keys[1], keys[0]);
      expect(keys[2], isNot(keys[0]));
      await closeApp(t, w);
    });

    testWidgets('that did not go through are said in another section too, and '
        'wait half a day', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      final Completer<void> gate = _onStart(w, FaultKind.noAnswer);
      await tapKey(t, 'papers-read');
      await _back(t);
      await tapKey(t, 'nav-/today');
      gate.complete();
      await settle(t);
      expect(
        find.descendant(
          of: find.byType(SnackBar),
          matching: find.textContaining("Rasmlar yetib borgani noma'lum."),
        ),
        findsOneWidget,
      );
      expect(find.byType(SnackBarAction), findsNothing);
      await t.pump(const Duration(hours: 11, minutes: 59));
      await tapKey(t, 'nav-/stock');
      expect(_key('stock-paper'), findsOneWidget);
      await t.pump(const Duration(minutes: 1));
      await settle(t);
      expect(_key('stock-paper'), findsNothing);
      expect(w.tray.state, isNull);
      await closeApp(t, w);
    });

    testWidgets('that did not go through are said where all branches are '
        'shown, and their branch is marked', (t) async {
      final ShellWorld w = ShellWorld();
      w.server.addBranch(id: 13, name: 'Yunusobod');
      stockOn(w);
      await openStock(t, w, bigLook, 30);
      await tapKey(t, 'stock-branch-13');
      await tapKey(t, 'stock-take');
      final Completer<void> gate = _onStart(w, FaultKind.status);
      await tapKey(t, 'papers-read');
      await _back(t);
      w.data.session.selectBranch(null);
      await settle(t);
      Finder mark(String text) => find.descendant(
        of: _key('stock-branch-13'),
        matching: find.text(text),
      );
      expect(mark('Rasmlar yuborilmoqda.'), findsOneWidget);
      gate.complete();
      await settle(t);
      expect(
        find.descendant(
          of: find.byType(SnackBar),
          matching: find.textContaining('Rasmlar yuborilmadi.'),
        ),
        findsOneWidget,
      );
      expect(mark('Rasmlar yuborilmadi.'), findsOneWidget);
      // Another branch has nothing to do with it
      await tapKey(t, 'stock-branch-12');
      expect(_key('stock-take'), findsOneWidget);
      expect(_key('stock-paper'), findsNothing);
      await closeApp(t, w);
    });

    testWidgets('the phone opens no gallery: what to do is said', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      w.photos.fails = const PickerStuck();
      await tapKey(t, 'stock-choose');
      expect(find.textContaining('Ilovani yopib'), findsOneWidget);
      w.photos.fails = const UnreadablePhoto();
      await tapKey(t, 'stock-choose');
      expect(find.textContaining('Ilovani yopib'), findsNothing);
      expect(find.textContaining('Rasm ochilmadi'), findsOneWidget);
      w.photos.fails = null;
      await tapKey(t, 'stock-choose');
      w.photos.fails = const PickerStuck();
      await tapKey(t, 'papers-add');
      expect(find.textContaining('Ilovani yopib'), findsOneWidget);
      await closeApp(t, w);
    });

    testWidgets('no camera: said, and the gallery is there', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.photos.hasCamera = false;
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      expect(_key('stock-no-camera'), findsOneWidget);
      await tapKey(t, 'stock-choose');
      await tapKey(t, 'papers-add');
      expect(w.photos.asked, <String>['camera', 'gallery:4', 'gallery:3']);
      await tapKey(t, 'papers-read');
      await untilRead(t);
      expect(_key('check-main'), findsOneWidget);
      // It opens after all: it is asked first again
      await goBack(t);
      w.photos.hasCamera = true;
      await tapKey(t, 'stock-take');
      await tapKey(t, 'papers-add');
      expect(w.photos.asked.skip(3), <String>['camera', 'camera']);
      await goBack(t);
      expect(_key('stock-no-camera'), findsNothing);
      await closeApp(t, w);
    });

    testWidgets(
      'others wait to be checked: asked before they are thrown away',
      (t) async {
        final ShellWorld w = ShellWorld();
        stockOn(w);
        await openStock(t, w);
        await readPaper(t, w);
        final int first = deskOf(w).current!.id;
        await goBack(t);
        await tapKey(t, 'stock-take');
        await tapKey(t, 'papers-read');
        await tapKey(t, 'other-open');
        expect(deskOf(w).current!.id, first);
        expect(_key('check-main'), findsOneWidget);
        await goBack(t);
        await tapKey(t, 'stock-paper');
        await tapKey(t, 'papers-read');
        await tapKey(t, 'other-new');
        await untilRead(t);
        expect(deskOf(w).current!.id, isNot(first));
        expect(_key('check-main'), findsOneWidget);
        await closeApp(t, w);
      },
    );

    testWidgets('a failed one is taken again, or left out', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.addAll(<FakePaper>[
        FakeStockPhotos.invoice,
        const FakePaper.failed('unreadable'),
        const FakePaper.failed('unreadable'),
      ]);
      w.photos.next.add(<FakePickedPhoto>[
        FakePickedPhoto(1),
        FakePickedPhoto(2),
      ]);
      await openStock(t, w);
      await tapKey(t, 'stock-choose');
      await tapKey(t, 'papers-read');
      await untilRead(t);
      expect(find.text("2-rasmni o'qib bo'lmadi"), findsOneWidget);
      w.photos.next.add(<FakePickedPhoto>[FakePickedPhoto(3)]);
      await tapKey(t, 'failed-again');
      await untilRead(t);
      expect(w.photos.asked.last, 'camera');
      expect(w.tray.state, isNull);
      expect(find.text("2-rasmni o'qib bo'lmadi"), findsOneWidget);
      await tapKey(t, 'failed-other');
      await untilRead(t);
      expect(find.text("7 ta masalliq o'qildi"), findsOneWidget);
      await closeApp(t, w);
    });

    testWidgets('one can leave while they are read, and come back', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.readsAtOnce = false;
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      await tapKey(t, 'papers-read');
      await tapKey(t, 'reading-back');
      expect(find.text("Rasmlar o'qilmoqda"), findsOneWidget);
      w.server.stockPhotos.finish();
      await untilRead(t);
      await tapKey(t, 'stock-open');
      expect(_key('check-main'), findsOneWidget);
      await closeApp(t, w);
    });

    testWidgets('are thrown away once the person is sure', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await readPaper(t, w);
      await tapKey(t, 'check-discard');
      await t.tap(find.text('Voz kechish').last);
      await settle(t);
      expect(_key('stock-take'), findsOneWidget);
      expect(_key('stock-open'), findsNothing);
      expect(w.server.stockPhotos.openOf(31, 12), isNull);
      await closeApp(t, w);
    });
  });

  group('the app was closed', () {
    /// Android closes the app while its camera is open.
    Future<ShellWorld> killed(
      WidgetTester t,
      ShellWorld w,
      String camera,
    ) async {
      w.photos.whileOpen = () => Completer<void>().future;
      await tapKey(t, camera);
      final TrayState? kept = w.tray.state;
      await closeApp(t, w);
      // A closed app says goodbye to nobody
      w.tray.state = kept;
      final ShellWorld next = w.again();
      next.photos.lostPhotos = <FakePickedPhoto>[FakePickedPhoto(9)];
      return next;
    }

    testWidgets('by the camera: the photo is added to those before', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      final ShellWorld next = await killed(t, w, 'papers-add');
      await openApp(t, next);
      expect(_key('paper-remove-2'), findsOneWidget);
      await tapKey(t, 'papers-read');
      await untilRead(t);
      expect(_key('check-main'), findsOneWidget);
      expect(next.tray.state, isNull);
      await closeApp(t, next);
    });

    testWidgets('by the camera, after a try nobody heard of: with one more '
        'photo it is another request', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      _onStart(w, FaultKind.noAnswer).complete();
      await tapKey(t, 'papers-read');
      final ShellWorld next = await killed(t, w, 'papers-add');
      await openApp(t, next);
      expect(_key('paper-remove-2'), findsOneWidget);
      await tapKey(t, 'papers-read');
      await untilRead(t);
      expect(_starts(next).toSet(), hasLength(2));
      await closeApp(t, next);
    });

    testWidgets('by the camera, for a photo that is taken again', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(const FakePaper.failed('unreadable'));
      await openStock(t, w);
      await readPaper(t, w);
      final ShellWorld next = await killed(t, w, 'failed-again');
      await openApp(t, next);
      await untilRead(t);
      expect(_key('check-main'), findsOneWidget);
      expect(next.photos.given.single.gone, isTrue);
      await closeApp(t, next);
    });

    testWidgets('by the camera, for a photo that is taken again and cannot '
        'be opened: said', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(const FakePaper.failed('unreadable'));
      await openStock(t, w);
      await readPaper(t, w);
      final ShellWorld next = await killed(t, w, 'failed-again');
      next.photos.lostPhotos = <FakePickedPhoto>[FakePickedPhoto.bad()];
      await openApp(t, next);
      expect(find.textContaining('Rasm ochilmadi'), findsOneWidget);
      expect(_key('failed-again'), findsOneWidget);
      await closeApp(t, next);
    });

    testWidgets('while the photos were on their way: they wait, and go as the '
        'same request', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      // The server has them, and the app does not live to hear it
      _onStart(w, FaultKind.lostAnswer);
      await tapKey(t, 'papers-read');
      final TrayState? kept = w.tray.state;
      await closeApp(t, w);
      w.tray.state = kept;
      w.server.faults.clear();
      final ShellWorld next = w.again();
      await openApp(t, next);
      expect(_key('papers-read'), findsNothing);
      await tapKey(t, 'nav-/stock');
      expect(
        find.textContaining("Rasmlar yetib borgani noma'lum."),
        findsOneWidget,
      );
      await tapKey(t, 'stock-paper');
      await tapKey(t, 'papers-read');
      await untilRead(t);
      expect(_key('check-main'), findsOneWidget);
      expect(_starts(next).toSet(), <String>{kept!.sent!.key});
      expect(next.tray.state, isNull);
      await closeApp(t, next);
    });

    testWidgets('by the camera for a photo that is taken again, and a paper '
        'waits beside it: each has its own', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(const FakePaper.failed('unreadable'));
      await openStock(t, w);
      await readPaper(t, w);
      await goBack(t);
      await tapKey(t, 'stock-take');
      await _back(t);
      await tapKey(t, 'stock-open');
      final ShellWorld next = await killed(t, w, 'failed-again');
      await openApp(t, next);
      await untilRead(t);
      expect(_key('check-main'), findsOneWidget);
      await goBack(t);
      expect(_key('stock-paper'), findsOneWidget);
      expect(next.tray.state!.pages, hasLength(1));
      await closeApp(t, next);
    });

    testWidgets('by the camera, for a photo that is taken again, and the '
        'server is not heard at first', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(const FakePaper.failed('unreadable'));
      await openStock(t, w);
      await readPaper(t, w);
      final ShellWorld next = await killed(t, w, 'failed-again');
      next.server.faults.add(
        FakeFault(path: '/stock/imports', kind: FaultKind.noAnswer),
      );
      await openApp(t, next);
      expect(next.photos.given.single.gone, isFalse);
      await t.tap(find.text('Qayta urinish'));
      await untilRead(t);
      await untilRead(t);
      expect(_key('check-main'), findsOneWidget);
      await closeApp(t, next);
    });

    testWidgets('by the camera: a page that was opened meanwhile is not '
        'closed', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      final ShellWorld next = await killed(t, w, 'stock-take');
      // The section comes after the person has gone to the settings
      next.server.faults.add(
        FakeFault(path: '/features', kind: FaultKind.noAnswer, times: 9),
      );
      await openApp(t, next);
      expect(find.byKey(_tab), findsNothing);
      await tapKey(t, 'shell-settings');
      next.server.faults.clear();
      await read(t, next);
      expect(_key('papers-read'), findsNothing);
      await goBack(t);
      expect(_key('paper-remove-1'), findsOneWidget);
      await closeApp(t, next);
    });

    testWidgets('long ago, or by somebody else: nothing opens or stays', (
      t,
    ) async {
      for (final bool other in const <bool>[true, false]) {
        final ShellWorld w = ShellWorld();
        stockOn(w);
        await openStock(t, w);
        final ShellWorld next = await killed(t, w, 'stock-take');
        final TrayState was = next.tray.state!;
        next.tray.state = TrayState(
          user: other ? 99 : was.user,
          store: was.store,
          branch: was.branch,
          at: other ? was.at : was.at.subtract(const Duration(hours: 13)),
          pages: was.pages,
          picking: was.picking,
        );
        await openApp(t, next);
        expect(_key('papers-read'), findsNothing);
        expect(next.tray.state, isNull);
        expect(next.photos.given.single.gone, isTrue);
        await closeApp(t, next);
      }
    });

    testWidgets('and the store has no photos any more: none stays', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      final ShellWorld next = await killed(t, w, 'papers-add');
      next.server.stores[7]!.stockPhoto = false;
      await openApp(t, next);
      expect(find.byKey(_tab), findsNothing);
      expect(next.tray.state, isNull);
      expect(next.photos.given.every((FakePickedPhoto p) => p.gone), isTrue);
      await closeApp(t, next);
    });

    testWidgets('while checking: what was typed is there', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(invoiceAsking());
      await openStock(t, w);
      await readPaper(t, w);
      final String field = fieldOf(rowOf(w, 'Un (oliy nav)'), OpenPlace.each);
      await typeIn(t, field, '50');
      await closeApp(t, w);

      final ShellWorld next = w.again();
      await openApp(t, next);
      await tapKey(t, 'nav-/stock');
      await tapKey(t, 'stock-open');
      expect(
        find.descendant(of: _key(field), matching: find.text('50')),
        findsOneWidget,
      );
      expect(find.text('Omborga kirim qilish'), findsOneWidget);
      await closeApp(t, next);
    });

    testWidgets('signed out: no photo stays on the phone', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      expect(w.tray.state, isNotNull);
      // One the page was not given yet
      final FakePickedPhoto late = FakePickedPhoto(2);
      w.photos.given.add(late);
      w.server.revoke(31);
      await read(t, w);
      expect(w.tray.state, isNull);
      expect(late.gone, isTrue);
      await closeApp(t, w);
    });

    testWidgets('the feature is taken away: no photo stays, and the page is '
        'closed', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      w.server.stores[7]!.stockPhoto = false;
      await read(t, w);
      expect(_key('papers-read'), findsNothing);
      expect(w.tray.state, isNull);
      await closeApp(t, w);
    });

    testWidgets('somebody else signs in over them: nothing of the one before '
        'is there', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      await _failLeft(t, w, FaultKind.noAnswer);
      expect(_key('stock-paper'), findsOneWidget);
      unawaited(w.server.signIn(w.data, staffId: 30));
      await settle(t);
      await leaveChecks(t);
      await tapKey(t, 'nav-/stock');
      expect(_key('stock-paper'), findsNothing);
      expect(_key('stock-take'), findsOneWidget);
      expect(w.tray.state, isNull);
      await closeApp(t, w);
    });
  });

  group('checking', () {
    testWidgets('the button leads to the empty places, above the keyboard', (
      t,
    ) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(hardPaper());
      await openStock(t, w);
      await readPaper(t, w);
      final List<String> fields = <String>[
        for (final StockRow r in deskOf(w).tally.rows)
          for (final OpenPlace p in r.open) fieldOf(r, p),
      ];
      expect(fields, hasLength(2));
      expect(find.text('Yana 2 ta joy qoldi'), findsOneWidget);
      await tapKey(t, 'check-main');
      expect(_focused(t, fields.first), isTrue);

      await showKeyboard(t);
      final double edge = t.view.physicalSize.height - 290;
      _inSight(t, _key('check-main'), above: edge);
      _inSight(t, _key(fields.first), above: t.getRect(_key('check-main')).top);
      await typeIn(t, fields.first, '3');
      expect(find.text('Yana 1 ta joy qoldi'), findsOneWidget);
      await t.testTextInput.receiveAction(TextInputAction.next);
      await settle(t);
      expect(_focused(t, fields.last), isTrue);
      _inSight(t, _key(fields.last), above: t.getRect(_key('check-main')).top);
      await typeIn(t, fields.last, '15,5');
      // Nobody has to close the keyboard for it
      await tapKey(t, 'check-main');
      await hideKeyboard(t);
      expect(_receipts(w), 1);
      expect(
        '${_applied(w).single.data}',
        allOf(contains('15.5'), contains('quantity: 3')),
      );
      await closeApp(t, w);
    });

    // A field of the list with a refusal standing there, and the fields of the sheet: none is covered
    for (final (Size size, double scale, double keyboard)
        in const <(Size, double, double)>[
          (Size(320, 640), 1.3, 260),
          (Size(320, 640), 2, 260),
          (Size(640, 360), 1, 200),
          (Size(800, 360), 1, 200),
          (Size(360, 380), 1, 200),
          (Size(640, 320), 2, 180),
        ]) {
      testWidgets('what is typed is in sight at ${size.width.toInt()}x'
          '${size.height.toInt()}, letters x$scale', (t) async {
        final ShellWorld w = ShellWorld();
        stockOn(w);
        w.server.stockPhotos.next.add(invoiceAsking());
        // The empty list of orders, under this page, is higher than a phone on its side
        final void Function(FlutterErrorDetails)? was = FlutterError.onError;
        FlutterError.onError = (FlutterErrorDetails e) {
          final bool isTheirs =
              e.informationCollector?.call().any(
                (DiagnosticsNode n) =>
                    n is DiagnosticsDebugCreator &&
                    (n.value! as DebugCreator).element
                            .findAncestorWidgetOfExactType<EmptyState>() !=
                        null,
              ) ??
              false;
          if (!isTheirs) was?.call(e);
        };
        await openStock(t, w, SceneLook(size: size, textScale: scale));
        await readPaper(t, w);
        final StockRow flour = rowOf(w, 'Un (oliy nav)');
        final String each = fieldOf(flour, OpenPlace.each);
        await typeIn(t, each, '50');
        t.testTextInput.hide();
        FocusManager.instance.primaryFocus?.unfocus();
        w.server.faults.add(
          FakeFault(path: '/apply', kind: FaultKind.noAnswer),
        );
        await tapKey(t, 'check-main');
        expect(find.byType(Notice), findsWidgets);
        Future<void> typed(String field) async {
          await t.ensureVisible(_key(field));
          await t.pump(const Duration(milliseconds: 300));
          await t.tap(_key(field));
          await settle(t);
          await showKeyboard(t, height: keyboard);
          expect(t.takeException(), isNull);
          final Rect r = t.getRect(_key(field));
          expect(r.bottom, lessThanOrEqualTo(size.height - keyboard + 1));
          for (final Offset at in <Offset>[
            r.topLeft + const Offset(20, 4),
            r.bottomLeft + const Offset(20, -4),
          ]) {
            expect(
              t.hitTestOnBinding(at).path.map((HitTestEntry e) => e.target),
              contains(t.renderObject(_key(field))),
              reason: '$field is covered at $at',
            );
          }
          FocusManager.instance.primaryFocus?.unfocus();
          await hideKeyboard(t);
        }

        await typed(each);
        await openLine(t, rowOf(w, 'Un (oliy nav)'));
        await typed('sheet-quantity');
        await typed('sheet-amount');
        // The way on is there, pinned or at the end
        await t.showKeyboard(_key('sheet-amount'));
        await showKeyboard(t, height: keyboard);
        await tapKey(t, 'sheet-save');
        await hideKeyboard(t);
        FlutterError.onError = was;
        expect(_key('sheet-save'), findsNothing);
        await closeApp(t, w);
      });
    }

    testWidgets('an alarm goes over it and takes nothing away', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(invoiceAsking());
      await openStock(t, w);
      await readPaper(t, w);
      final String field = fieldOf(rowOf(w, 'Un (oliy nav)'), OpenPlace.each);
      await typeIn(t, field, '50');
      w.server.addOrder();
      await read(t, w);
      expect(_key('alarm-mute'), findsOneWidget);
      await muteAll(t);
      expect(
        find.descendant(of: _key(field), matching: find.text('50')),
        findsOneWidget,
      );
      await tapKey(t, 'check-main');
      expect(_receipts(w), 1);
      await closeApp(t, w);
    });

    testWidgets('a line: another ingredient, left out, brought back', (
      t,
    ) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await readPaper(t, w);
      await openLine(t, rowOf(w, 'Sabzi'));
      await typeIn(t, 'sheet-name', 'pi');
      await tapKey(t, 'sheet-save');
      // Typed, but nothing chosen
      expect(_key('sheet-save'), findsOneWidget);
      await tapKey(t, 'sheet-choose-4');
      await typeIn(t, 'sheet-amount', '145000');
      // Left another way than by the button: what was typed stays
      await goBack(t);
      final StockRow row = deskOf(w).tally.rows
          .firstWhere((StockRow r) => r.line.name == 'Sabzi');
      expect((row.target.name, row.amount), ('Piyoz', '145000'));
      await openLine(t, row);
      await tapKey(t, 'sheet-skip');
      expect(deskOf(w).tally.rows, hasLength(6));
      await tapKey(t, 'line-back-${row.line.key}');
      expect(deskOf(w).tally.rows, hasLength(7));
      await closeApp(t, w);
    });

    testWidgets('a doubt with two likely answers is settled in the list', (
      t,
    ) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await readPaper(t, w);
      final StockRow onions = rowOf(w, 'Piyoz');
      await openLine(t, onions);
      await tapKey(t, 'option-${onions.line.key}-1');
      expect(rowOf(w, 'Piyoz').quantity, '30');
      expect(_key('option-${onions.line.key}-1'), findsNothing);
      await openLine(t, onions);
      await tapKey(t, 'option-${onions.line.key}-other');
      expect(_key('sheet-save'), findsOneWidget);
      await closeApp(t, w);
    });

    testWidgets('the sheet keeps what is typed when the app is put away', (
      t,
    ) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await readPaper(t, w);
      await openLine(t, rowOf(w, 'Sabzi'));
      await typeIn(t, 'sheet-quantity', '21,5');
      setAppState(t, toBackground);
      await settle(t);
      expect(rowOf(w, 'Sabzi').quantity, '21.5');
      setAppState(t, toFront);
      await settle(t);
      await closeApp(t, w);
    });

    testWidgets('the sheet or the photo closes alone when the list is gone', (
      t,
    ) async {
      for (final bool sheet in const <bool>[true, false]) {
        final ShellWorld w = ShellWorld();
        stockOn(w);
        await openStock(t, w);
        await readPaper(t, w);
        sheet
            ? await openLine(t, deskOf(w).tally.rows.first)
            : await tapKey(t, 'check-photo');
        final PartnerData other = w.server.data(
          store: MemoryKeyValueStore(),
          live: FakePartnerLive(),
        );
        unawaited(w.server.signIn(other, staffId: 31));
        await settle(t);
        final StockDesk theirs = other.stockPhotos.desk(12);
        unawaited(theirs.look());
        await settle(t);
        unawaited(theirs.apply());
        await settle(t);
        expect(_receipts(w), 1);
        // The news comes twice before the sheet is gone
        unawaited(deskOf(w).read().then((void _) => deskOf(w).read()));
        await settle(t);
        expect(_key('import-on'), findsOneWidget);
        unawaited(other.dispose());
        await closeApp(t, w);
      }
    });

    testWidgets('a comma stays one key by key and pasted, of pieces too', (
      t,
    ) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.next.add(
        FakePaper(<Map<String, Object?>>[
          ...FakeStockPhotos.marketList.lines,
          FakeStockPhotos.line(
            'Стакан',
            'Stakan',
            null,
            '90000',
            unit: 'piece',
            base: 'piece',
            pack: ('2', 'box', 'quti', null),
            ask: 'pack',
          ),
        ]),
      );
      await openStock(t, w);
      await readPaper(t, w);
      const Map<String, String> pasted = <String, String>{
        '1,5': '1.5',
        '1.5': '1.5',
        '1 500': '1500',
      };
      Future<void> both(String field, String? Function() value) async {
        for (final String keys in const <String>['1,5', '1.5']) {
          await typeIn(t, field, '');
          await typeKeys(t, field, keys);
          expect(value(), '1.5', reason: '$field: $keys');
        }
        for (final MapEntry<String, String> one in pasted.entries) {
          await typeIn(t, field, '');
          await typeIn(t, field, one.key);
          expect(value(), one.value, reason: '$field: ${one.key} pasted');
        }
      }

      // "How many pieces in one sack", in the list
      final StockRow cups = rowOf(w, 'Stakan');
      final String each = fieldOf(cups, OpenPlace.each);
      await t.ensureVisible(_key(each));
      await both(each, () => rowOf(w, 'Stakan').eachTyped);

      // The quantity, in the sheet
      final StockRow salt = rowOf(w, 'Tuz');
      await openLine(t, salt);
      await tapKey(t, 'unit-piece');
      await both('sheet-quantity', () {
        final EditableText field = t.widget<EditableText>(
          find.descendant(
            of: _key('sheet-quantity'),
            matching: find.byType(EditableText),
          ),
        );
        expect(field.keyboardType.decimal, isTrue);
        return Decimals.typed(field.controller.text);
      });
      await closeApp(t, w);
    });

    testWidgets('the name of a new ingredient, cleared letter by letter, is '
        'asked for; left so, it is the one before', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await readPaper(t, w);
      await openLine(t, rowOf(w, 'Tomat pastasi'));
      for (final String text in const <String>['Tom', 'To', 'T', '']) {
        await typeIn(t, 'sheet-name', text);
      }
      await tapKey(t, 'sheet-save');
      expect(_key('sheet-save'), findsOneWidget);
      await goBack(t);
      expect(rowOf(w, 'Tomat pastasi').target.isNew, isTrue);
      await closeApp(t, w);
    });

    testWidgets('nobody without the right to costs sees a sum', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w, money: false);
      await openStock(t, w);
      await readPaper(t, w);
      expect(find.textContaining('avval'), findsNothing);
      // How much the sack holds is guessed from the price, which is not theirs to know
      await typeIn(t, fieldOf(rowOf(w, 'Un (oliy nav)'), OpenPlace.each), '50');
      await tapKey(t, 'check-main');
      expect(_receipts(w), 1);
      expect(
        _key('receipt-${w.server.stockPhotos.receipts.single['uuid']}'),
        findsOneWidget,
      );
      expect(
        find.descendant(
          of: _key('receipt-${w.server.stockPhotos.receipts.single['uuid']}'),
          matching: find.textContaining("so'm"),
        ),
        findsNothing,
      );
      await closeApp(t, w);
    });
  });

  group('into the stock', () {
    Future<ShellWorld> ready(WidgetTester t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      await openStock(t, w);
      await readPaper(t, w);
      return w;
    }

    testWidgets('no answer: the same press again, one receipt', (t) async {
      final ShellWorld w = await ready(t);
      w.server.fault('/apply');
      await tapKey(t, 'check-main');
      expect(find.textContaining('Javob kelmadi'), findsOneWidget);
      await tapKey(t, 'check-main');
      expect(_receipts(w), 1);
      expect(<Object?>{
        for (final RequestOptions r in _applied(w))
          r.headers['Idempotency-Key'],
      }, hasLength(1));
      expect(_key('stock-done'), findsOneWidget);
      await closeApp(t, w);
    });

    testWidgets('other numbers are in the stock, and the app was closed: the '
        'section says it until it is put away', (t) async {
      final ShellWorld w = await ready(t);
      w.server
        ..fault('/apply', kind: FaultKind.lostAnswer)
        ..override = (RequestOptions o) =>
            _applied(w).isNotEmpty && o.method == 'GET'
            ? const FakeResponse(503, null)
            : null;
      await tapKey(t, 'check-main');
      await openLine(t, rowOf(w, 'Sabzi'));
      await typeIn(t, 'sheet-quantity', '19');
      await tapKey(t, 'sheet-save');
      await closeApp(t, w);
      w.server.override = null;

      ShellWorld next = w.again();
      await openApp(t, next);
      await tapKey(t, 'nav-/stock');
      expect(
        find.descendant(
          of: _key('stock-news'),
          matching: find.textContaining(
            RegExp(r'yozilgan \(№ 418, .*\)\. .*farq qiladi'),
          ),
        ),
        findsOneWidget,
      );
      expect(_key('stock-done'), findsNothing);
      await tapKey(t, 'stock-news-close');
      expect(_key('stock-news'), findsNothing);
      await closeApp(t, next);
      next = next.again();
      await openApp(t, next);
      await tapKey(t, 'nav-/stock');
      expect(_key('stock-news'), findsNothing);
      await closeApp(t, next);
    });

    testWidgets('no answer, and the receipt cannot be read: it is in the '
        'stock, and the section says so', (t) async {
      final ShellWorld w = await ready(t);
      w.server
        ..fault('/apply', kind: FaultKind.lostAnswer)
        ..fault('/receipts/');
      await tapKey(t, 'check-main');
      expect(_key('stock-take'), findsOneWidget);
      expect(
        find.descendant(
          of: _key('stock-news'),
          matching: find.textContaining('allaqachon omborga yozilgan'),
        ),
        findsOneWidget,
      );
      expect(_receipts(w), 1);
      await closeApp(t, w);
    });

    testWidgets('a colleague was quicker: said, no second receipt', (t) async {
      final ShellWorld w = await ready(t);
      final PartnerData other = w.server.data(
        store: MemoryKeyValueStore(),
        live: FakePartnerLive(),
      );
      unawaited(w.server.signIn(other, staffId: 31));
      await settle(t);
      final StockDesk theirs = other.stockPhotos.desk(12);
      unawaited(theirs.look());
      await settle(t);
      unawaited(theirs.apply());
      await settle(t);
      expect(_receipts(w), 1);
      await tapKey(t, 'check-main');
      expect(_receipts(w), 1);
      expect(find.text('Bu kirim allaqachon omborga yozilgan'), findsOneWidget);
      await tapKey(t, 'import-on');
      expect(_key('stock-take'), findsOneWidget);
      unawaited(other.dispose());
      await closeApp(t, w);
    });

    testWidgets('the same paper, a price far from the usual: pressed twice', (
      t,
    ) async {
      final ShellWorld w = await ready(t);
      await tapKey(t, 'check-main');
      await tapKey(t, 'stock-take');
      await tapKey(t, 'papers-read');
      await untilRead(t);
      // From the start: this number is in the stock already
      expect(
        find.textContaining("Ikki marta kiritib qo'ymang"),
        findsOneWidget,
      );
      w.server.stockPhotos.ingredients.values.first.price = '9500';
      await tapKey(t, 'check-main');
      expect(find.textContaining("Narxi keskin o'zgargan"), findsOneWidget);
      expect(_receipts(w), 1);
      await tapKey(t, 'check-main');
      expect(_receipts(w), 2);
      await closeApp(t, w);
    });

    testWidgets('the plan is over: said, and the photos stay', (t) async {
      final ShellWorld w = ShellWorld();
      stockOn(w);
      w.server.stockPhotos.subscriptionLocked = true;
      await openStock(t, w);
      await tapKey(t, 'stock-take');
      await tapKey(t, 'papers-read');
      expect(find.textContaining('Obuna'), findsOneWidget);
      expect(_key('paper-remove-1'), findsOneWidget);
      await closeApp(t, w);
    });
  });
}
