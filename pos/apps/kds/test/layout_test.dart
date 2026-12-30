import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_kds/src/board/board_view.dart';
import 'package:rizqim_kds/src/board/skewer_groups.dart';
import 'package:rizqim_kds/src/settings/kds_settings.dart';
import 'package:rizqim_kds/src/widgets/compact_ticket_card.dart';
import 'package:rizqim_kds/src/widgets/line_marks.dart';
import 'package:rizqim_kds/src/widgets/mangal_card.dart';
import 'package:rizqim_kds/src/widgets/ticket_card.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

/// What the cook reads from two metres (design wave, 30.12.2026): sizes and places on the three kinds of card.
void main() {
  final DateTime now = DateTime.utc(2026, 12, 30, 12);

  BoardTicket entry({
    String type = 'dine_in',
    String? table = '7',
    int? queue,
    String? plate,
    bool voided = false,
  }) => BoardTicket(
    ticket: KitchenTicket.fromJson(<String, Object?>{
      'uuid': 'u',
      'short_code': 'P105',
      'status': 'preparing',
      'type': type,
      'channel': 'pos_hall',
      'hall_ref': table == null ? null : 'Xonalar',
      'table_ref': table,
      'queue_number': queue,
      'table_label': plate,
      'waiting_seconds': 60,
      'items': <Object?>[
        <String, Object?>{
          'id': 1,
          'product_name': 'Choy',
          'quantity': 2,
          'unit': 'piece',
          'quantity_label': '2',
          'kitchen_status': 'sent',
          'fire_mode': 'now',
        },
      ],
    }, receivedAt: now),
    waiting: (_) => const Duration(minutes: 1),
    posOrder: true,
    voided: voided,
  );

  Future<void> pump(
    WidgetTester tester,
    Widget card, {
    double width = 600,
    double font = 1,
  }) async {
    tester.view
      ..physicalSize = const Size(700, 900)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        theme: RzTheme.light(),
        home: Scaffold(
          body: Align(
            alignment: Alignment.topLeft,
            child: MediaQuery.withClampedTextScaling(
              minScaleFactor: font,
              maxScaleFactor: font,
              child: SizedBox(width: width, child: card),
            ),
          ),
        ),
      ),
    );
  }

  final ValueNotifier<DateTime> clock = ValueNotifier<DateTime>(now);
  Widget ticket(BoardTicket e) => TicketCard(
    entry: e,
    clock: clock,
    settings: const KdsSettings(),
    canManage: true,
    isNew: false,
    isLineBusy: (_) => false,
    orderBusy: false,
    onLineTap: (_) {},
    onBumpAll: () {},
    onBumpCourse: (_) {},
    onMarkReady: () {},
  );
  Widget compact(BoardTicket e) => CompactTicketCard(
    entry: e,
    clock: clock,
    settings: const KdsSettings(),
    canManage: true,
    isNew: false,
    isLineBusy: (_) => false,
    orderBusy: false,
    onLineTap: (_) {},
    onBumpAll: () {},
  );
  Widget mangal(BoardTicket e) => MangalCard(
    entry: e,
    clock: clock,
    settings: const KdsSettings(),
    canManage: true,
    isNew: false,
    isLineBusy: (_) => false,
    orderBusy: false,
    onGroupTap: (SkewerGroup _) {},
    onBumpAll: () {},
  );

  double sizeOf(WidgetTester tester, Finder f) =>
      tester.widget<Text>(f).style!.fontSize!;

  /// Largest text size used for [text] inside a [Text.rich].
  double spanSize(WidgetTester tester, String text) {
    double size = 0;
    tester.widget<Text>(find.textContaining(text)).textSpan!.visitChildren((
      InlineSpan s,
    ) {
      if (s is TextSpan && (s.text ?? '').startsWith(text)) {
        size = s.style!.fontSize!;
      }
      return true;
    });
    return size;
  }

  testWidgets('ticket: the table is large, the count larger than the dish', (
    WidgetTester tester,
  ) async {
    await pump(tester, ticket(entry()));
    expect(spanSize(tester, 'Stol 7'), greaterThanOrEqualTo(24));
    expect(
      sizeOf(tester, find.text('2×')),
      greaterThan(sizeOf(tester, find.text('Choy'))),
    );
  });

  testWidgets('compact card: the table is there, the clock at the right edge', (
    WidgetTester tester,
  ) async {
    await pump(tester, compact(entry()));
    expect(find.text('Stol 7'), findsOneWidget);
    // 10 px of padding
    expect(tester.getTopRight(find.text('1:00')).dx, closeTo(590, 1));
  });

  testWidgets('mangal card without a table: the number is large', (
    WidgetTester tester,
  ) async {
    await pump(tester, mangal(entry(type: 'delivery', table: null)));
    expect(sizeOf(tester, find.text('#P105')), greaterThan(30));
    expect(sizeOf(tester, find.text('Yetkazish')), lessThan(20));

    await pump(tester, mangal(entry(type: 'pickup', table: null, queue: 17)));
    expect(sizeOf(tester, find.text('№17')), greaterThan(30));
    expect(find.text('#P105'), findsOneWidget);

    await pump(tester, mangal(entry()));
    expect(sizeOf(tester, find.text('Stol 7')), greaterThan(30));
  });

  for (final (String name, Widget Function(BoardTicket) card)
      in <(String, Widget Function(BoardTicket))>[
        ('ticket', ticket),
        ('compact card', compact),
        ('mangal card', mangal),
      ]) {
    testWidgets('$name: a cancelled order has no clock, the word instead', (
      WidgetTester tester,
    ) async {
      await pump(tester, card(entry(voided: true)));
      expect(find.text('1:00'), findsNothing);
      expect(
        sizeOf(tester, find.text(VoidBadge.label)),
        greaterThanOrEqualTo(21),
      );
      expect(
        tester.getTopRight(find.text(VoidBadge.label)).dx,
        greaterThan(580),
      );
    });
  }

  /// The whole text is drawn: nothing cut, nothing pushed out of the card.
  void expectWhole(WidgetTester tester, String text, double width) {
    final Finder f = find.text(text);
    final RenderParagraph p = tester.renderObject<RenderParagraph>(
      find.descendant(of: f, matching: find.byType(RichText)),
    );
    expect(p.didExceedMaxLines, isFalse, reason: '"$text" is cut');
    expect(
      p.size.width + 0.5,
      greaterThanOrEqualTo(p.getMaxIntrinsicWidth(double.infinity)),
      reason: '"$text" is cut',
    );
    final Rect r = tester.getRect(f);
    expect(r.left, greaterThanOrEqualTo(0));
    expect(r.right, lessThanOrEqualTo(width));
  }

  for (final double width in <double>[410, 370]) {
    for (final double font in <double>[1, 1.2, 1.4]) {
      testWidgets(
        'a cancelled counter order, $width px, font $font: number, plate and word are whole',
        (WidgetTester tester) async {
          for (final int queue in <int>[17, 117]) {
            for (final String plate in <String>['12', 'Ayvon 3']) {
              await pump(
                tester,
                ticket(
                  entry(
                    type: 'pickup',
                    table: null,
                    queue: queue,
                    plate: plate,
                    voided: true,
                  ),
                ),
                width: width,
                font: font,
              );
              expectWhole(tester, '№$queue', width);
              expectWhole(tester, TablePlate.text(plate), width);
              expectWhole(tester, VoidBadge.label, width);
              expect(
                tester
                    .getRect(find.text('№$queue'))
                    .overlaps(tester.getRect(find.text(VoidBadge.label))),
                isFalse,
              );
            }
          }
        },
      );
    }
  }

  testWidgets('a cancelled mangal order keeps a long place whole', (
    WidgetTester tester,
  ) async {
    // The test font is one em a letter: this is as wide as "Katta banket zali" is on the tablet
    await pump(
      tester,
      mangal(entry(table: 'Ayvon 3', voided: true)),
      width: 440,
    );
    expectWhole(tester, 'Ayvon 3', 440);
    expectWhole(tester, VoidBadge.label, 440);
  });
}
