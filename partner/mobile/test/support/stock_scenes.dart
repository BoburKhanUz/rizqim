import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';

import 'fake_photos.dart';
import 'shell_harness.dart';
import 'shell_scenes.dart';

/// The store has "Ombor", and its people may take goods in: Vali (30, every branch) and Ali (31, branch 12).
void stockOn(ShellWorld w, {bool money = true}) {
  w.server.stores[7]!.stockPhoto = true;
  for (final int id in const <int>[30, 31]) {
    final FakeStaff person = w.server.staff[id]!;
    person.permissions = <String>{...person.permissions, 'costs.view'};
    if (!money) person.permissions.remove('costs.view');
  }
  w.server.stockPhotos.stockUp();
}

const SceneLook bigLook = SceneLook(size: bigPhone);

Future<void> openStock(
  WidgetTester t,
  ShellWorld w, [
  SceneLook l = bigLook,
  int as = 31,
]) async {
  await openApp(
    t,
    w,
    signedIn: as,
    size: l.size,
    textScale: l.textScale,
    themeMode: l.themeMode,
  );
  await tapKey(t, 'nav-/stock');
}

StockDesk deskOf(ShellWorld w, [int branch = 12]) =>
    w.data.stockPhotos.desk(branch);

/// The line with this name as it stands in the list.
StockRow rowOf(ShellWorld w, String name) => <StockRow>[
  ...deskOf(w).tally.rows,
  ...deskOf(w).tally.skipped,
].firstWhere((StockRow r) => r.target.name == name);

String fieldOf(StockRow row, OpenPlace place) =>
    'field-${row.line.key}-${place.name}';

/// Presses the line at its name: the middle of it may be a field.
Future<void> openLine(WidgetTester t, StockRow row) async {
  final Finder line = find.byKey(Key('line-${row.line.key}'));
  await t.ensureVisible(line);
  await t.pump(const Duration(milliseconds: 300));
  await t.tapAt(t.getTopLeft(line) + const Offset(40, 20));
  await settle(t);
}

/// Presses "Rasmga olish", then "O'qishni boshlash", and waits until the photos are read.
Future<void> readPaper(WidgetTester t, ShellWorld w) async {
  await tapKey(t, 'stock-take');
  await tapKey(t, 'papers-read');
  await untilRead(t);
}

/// The page asks about the photos again after a while.
Future<void> untilRead(WidgetTester t) async {
  await t.pump(const Duration(seconds: 4));
  await settle(t);
}

/// The keyboard of the phone takes its part of the screen.
Future<void> showKeyboard(WidgetTester t, {double height = 290}) async {
  t.view.viewInsets = FakeViewPadding(bottom: height);
  addTearDown(t.view.resetViewInsets);
  await settle(t);
}

Future<void> hideKeyboard(WidgetTester t) async {
  t.view.resetViewInsets();
  await settle(t);
}

/// The paper of the drawing: nobody knows how much one sack of flour holds.
FakePaper invoiceAsking() => FakePaper(<Map<String, Object?>>[
  ...FakeStockPhotos.invoice.lines.take(6),
  FakeStockPhotos.line(
    'Мука в/с',
    'Un (oliy nav)',
    null,
    '300000',
    pack: ('1', 'sack', 'qop', null),
    ask: 'pack',
    top: 0.672,
  ),
], head: FakeStockPhotos.invoice.head);

/// Long words, nothing known, every kind of doubt.
FakePaper hardPaper() => FakePaper(
  <Map<String, Object?>>[
    FakeStockPhotos.line(
      'Зелень ассорти (укроп, кинза, петрушка)',
      "Ko'katlar aralashmasi (shivit, kashnich, petrushka)",
      null,
      '20000',
      unit: 'bunch',
      base: 'piece',
      units: const <(String, String)>[('bunch', "bog'lam"), ('kg', 'kg')],
      ask: 'quantity',
    ),
    FakeStockPhotos.line(
      'Говядина',
      "Go'sht (mol, suyaksiz)",
      null,
      '1530000',
      ask: 'quantity',
      options: const <(String?, String?)>[
        ('15', '1530000.00'), ('75', '1530000.00'), //
      ],
    ),
    FakeStockPhotos.line(
      'Масло сливочное',
      "Sariyog'",
      '12.5',
      '128500000',
      marks: const <String>['sum_mismatch', 'repeated', 'unsure'],
    ),
    FakeStockPhotos.line(
      'Пакеты (подарок)',
      'Paket',
      '100',
      null,
      unit: 'piece',
      base: 'piece',
      leaveOut: 'free',
    ),
    FakeStockPhotos.line(
      'Возврат бутылок',
      'Shisha idish',
      '4',
      '12000',
      unit: 'piece',
      base: 'piece',
      leaveOut: 'return',
    ),
  ],
  head: const <String, Object?>{
    'number': '77',
    'date': '2026-12-30',
    'supplier': 'ООО «Namuna Savdo»',
    'total': '131000000.00',
  },
);

void _before(ShellWorld w, {bool money = true}) {
  stockOn(w, money: money);
  final List<FakeIngredient> all = w.server.stockPhotos.ingredients.values
      .toList();
  for (final (int n, String sum, Duration later)
      in const <(int, String, Duration)>[
        (2, '230000', Duration(hours: 22)),
        (3, '970000', Duration(hours: 48)),
        (5, '256800', Duration(hours: 3)),
      ]) {
    w.server.stockPhotos.addReceipt(
      <(FakeIngredient, String, String?)>[
        for (final FakeIngredient i in all.take(n)) (i, '10', sum),
      ],
      by: 'Dilnoza',
      number: n == 3 ? null : '31$n',
      date: n == 3 ? null : '2026-12-27',
      supplier: n == 3 ? null : 'ООО «Namuna Savdo»',
      voided: n == 2,
    );
    w.server.advance(later);
  }
}

SceneOpener _check(FakePaper Function() paper) =>
    (WidgetTester t, ShellWorld w, SceneLook l) async {
      _before(w);
      w.server.stockPhotos.next.add(paper());
      await openStock(t, w, l);
      await readPaper(t, w);
    };

/// Every state of "Ombor", by name.
final Map<String, SceneOpener> stockScenes = <String, SceneOpener>{
  'stock_tab': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    await openStock(t, w, l);
  },
  'stock_tab_which': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    await openStock(t, w, l, 30);
  },
  'stock_tab_branch': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    await openStock(t, w, l, 30);
    await tapKey(t, 'stock-branch-12');
  },
  'stock_receipt': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    await openStock(t, w, l);
    await t.drag(find.byKey(const Key('stock-choose')), const Offset(0, -300));
    await settle(t);
    for (final Map<String, Object?> r in w.server.stockPhotos.receipts.take(
      3,
    )) {
      await tapKey(t, 'receipt-${r['uuid']}');
    }
  },
  'stock_waiting_no_camera': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.photos.hasCamera = false;
    await openStock(t, w, l);
    await tapKey(t, 'stock-choose');
    await tapKey(t, 'papers-read');
    await goBack(t);
    await untilRead(t);
    await tapKey(t, 'stock-take');
  },
  'stock_photos': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    await openStock(t, w, l);
    await tapKey(t, 'stock-take');
  },
  'stock_photos_problems': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.photos.next.add(<FakePickedPhoto>[
      FakePickedPhoto(1, isSmall: true),
      FakePickedPhoto.bad(),
      FakePickedPhoto(2),
      FakePickedPhoto(3),
      FakePickedPhoto(4),
    ]);
    await openStock(t, w, l);
    await tapKey(t, 'stock-choose');
  },
  'stock_photos_other': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    await openStock(t, w, l);
    await readPaper(t, w);
    await goBack(t);
    await tapKey(t, 'stock-take');
    await tapKey(t, 'papers-read');
  },
  'stock_reading': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.server.stockPhotos.readsAtOnce = false;
    w.photos.next.add(<FakePickedPhoto>[
      FakePickedPhoto(1),
      FakePickedPhoto(2),
    ]);
    await openStock(t, w, l);
    await tapKey(t, 'stock-choose');
    await tapKey(t, 'papers-read');
  },
  'stock_sending': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.server.faults.add(
      FakeFault(
        path: RegExp(r'/stock/imports$'),
        method: 'POST',
        kind: FaultKind.slow,
        gate: Completer<void>(),
      ),
    );
    await openStock(t, w, l);
    await tapKey(t, 'stock-take');
    await tapKey(t, 'papers-read');
  },
  'stock_unsent': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    final Completer<void> gate = Completer<void>();
    w.server.faults.add(
      FakeFault(
        path: RegExp(r'/stock/imports$'),
        method: 'POST',
        kind: FaultKind.noAnswer,
        gate: gate,
      ),
    );
    await openStock(t, w, l);
    await tapKey(t, 'stock-take');
    await tapKey(t, 'papers-read');
    await t.binding.handlePopRoute();
    await settle(t);
    gate.complete();
    await settle(t);
  },
  'stock_on_its_way': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.server.faults.add(
      FakeFault(
        path: RegExp(r'/stock/imports$'),
        method: 'POST',
        kind: FaultKind.noAnswer,
        gate: Completer<void>(),
      ),
    );
    await openStock(t, w, l);
    await tapKey(t, 'stock-take');
    await tapKey(t, 'papers-read');
    await t.binding.handlePopRoute();
    await settle(t);
  },
  'stock_which_unsent': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.server.faults.add(
      FakeFault(
        path: RegExp(r'/stock/imports$'),
        method: 'POST',
        kind: FaultKind.noAnswer,
      ),
    );
    await openStock(t, w, l, 30);
    await tapKey(t, 'stock-branch-12');
    await tapKey(t, 'stock-take');
    await tapKey(t, 'papers-read');
    await t.binding.handlePopRoute();
    await settle(t);
    w.data.session.selectBranch(null);
    await settle(t);
  },
  'stock_failed': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.server.stockPhotos.next
      ..add(FakeStockPhotos.invoice)
      ..add(const FakePaper.failed('unreadable'));
    w.photos.next.add(<FakePickedPhoto>[
      FakePickedPhoto(1),
      FakePickedPhoto(2),
    ]);
    await openStock(t, w, l);
    await tapKey(t, 'stock-choose');
    await tapKey(t, 'papers-read');
    await untilRead(t);
  },
  'stock_failed_both': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.server.stockPhotos.next
      ..add(const FakePaper.failed('unavailable'))
      ..add(const FakePaper.failed('unreadable'));
    w.photos.next.add(<FakePickedPhoto>[
      FakePickedPhoto(1),
      FakePickedPhoto(2),
    ]);
    await openStock(t, w, l);
    await tapKey(t, 'stock-choose');
    await tapKey(t, 'papers-read');
    await untilRead(t);
  },
  'stock_check_asks': _check(invoiceAsking),
  'stock_check_typing': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _check(invoiceAsking)(t, w, l);
    await tapKey(t, 'check-main');
    await showKeyboard(t, height: l.size.height > 700 ? 290 : 240);
    final StockRow flour = rowOf(w, 'Un (oliy nav)');
    await typeIn(t, fieldOf(flour, OpenPlace.each), '50');
  },
  'stock_check_clear': _check(() => FakeStockPhotos.invoice),
  'stock_check_hard': _check(hardPaper),
  'stock_check_hard_end': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _check(hardPaper)(t, w, l);
    await t.ensureVisible(find.byKey(const Key('check-discard')));
    await settle(t);
  },
  'stock_check_none': _check(() => const FakePaper(<Map<String, Object?>>[])),
  'stock_check_no_money': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w, money: false);
    await openStock(t, w, l);
    await readPaper(t, w);
  },
  'stock_sheet': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _check(invoiceAsking)(t, w, l);
    await openLine(t, rowOf(w, 'Tomat pastasi'));
  },
  'stock_sheet_typing': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _check(invoiceAsking)(t, w, l);
    await openLine(t, rowOf(w, 'Tomat pastasi'));
    await showKeyboard(t, height: l.size.height > 700 ? 290 : 240);
    await typeIn(t, 'sheet-name', 'un');
  },
  'stock_sheet_empty': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _check(hardPaper)(t, w, l);
    await openLine(t, deskOf(w).tally.rows.first);
    await tapKey(t, 'sheet-save');
  },
  'stock_viewer': (WidgetTester t, ShellWorld w, SceneLook l) async {
    _before(w);
    w.photos.next.add(<FakePickedPhoto>[
      FakePickedPhoto(1),
      FakePickedPhoto(2),
    ]);
    w.server.stockPhotos.next
      ..add(invoiceAsking())
      ..add(const FakePaper(<Map<String, Object?>>[]));
    await openStock(t, w, l);
    await tapKey(t, 'stock-choose');
    await tapKey(t, 'papers-read');
    await untilRead(t);
    await tapKey(t, 'check-photo');
  },
  'stock_refused': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _check(() => FakeStockPhotos.marketList)(t, w, l);
    await typeIn(t, fieldOf(rowOf(w, "Ko'kat"), OpenPlace.quantity), '3');
    w.server.stockPhotos.ingredients.values.first.price = '9500';
    await tapKey(t, 'check-main');
  },
  'stock_done': (WidgetTester t, ShellWorld w, SceneLook l) async {
    await _check(() => FakeStockPhotos.invoice)(t, w, l);
    await tapKey(t, 'check-main');
  },
};

/// Lets the photos of the screen be read, for a picture of it: outside of the fake time of a widget test.
Future<void> showPictures(WidgetTester t) async {
  for (int i = 0; i < 6; i++) {
    await t.runAsync(
      () => Future<void>.delayed(const Duration(milliseconds: 60)),
    );
    await t.pump();
  }
}
