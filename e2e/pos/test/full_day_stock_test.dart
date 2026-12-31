/// Wave R "ombor bilan to'liq kun": one working day of a restaurant that keeps recipes and a store room, on the real
/// stack (the seed's `stockday` store), every number followed from the bazaar to the owner's nightly Telegram report.
///
/// The owner types the ingredients, their prices and the recipes (limonad stays without one); the morning's bazaar
/// is a stock-in; the cook counts the store room blind and the manager approves it (the opening count); meat is
/// bought once more; the hall sells through the day (three tables, cash, card and QR, 10 % service, a cooked plate
/// sent back, a refund); the cost/stock sweep runs (`costing:sweep`, as the scheduler does every five minutes) and
/// the balances drop by exactly the recipes' amounts; the manager writes spoiled carrots and dropped bread off; the
/// cook counts again blind, the manager sees the differences and approves; the variance report names the missing
/// meat; rice is under its threshold; Z; the nightly report, the profit message and the stock message are rendered
/// by the real job (only the Telegram Bot API is faked: support/nightly_report.php).
///
/// What must agree: the report's revenue = the shift's totals; cost = sold × recipe × price; and for every
/// ingredient, stock = receipts − recipe usage − waste + count adjustment.
@Timeout(Duration(minutes: 8))
library;

import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:test/test.dart';

import 'support/backend.dart';
import 'support/menu.dart';
import 'support/pilot.dart';
import 'support/stack.dart';

/// A quantity or a sum as the API writes it ("18.950000"), in millionths, to compare exactly.
int micro(Object? value) => (double.parse('$value') * 1000000).round();

/// One ingredient of the day: what the bazaar brought, what the recipes, the bin and the count did to it.
class Ingredient {
  Ingredient(
    this.name,
    this.unit, {
    required this.bought,
    required this.paid,
    required this.minimum,
  });

  final String name;

  /// `kg` or `piece`.
  final String unit;

  /// The morning's stock-in and what was paid for it.
  final String bought;
  final int paid;

  /// "Kam qoldi" threshold.
  final String minimum;
  late int id;

  /// In millionths of the base unit: every receipt, what the sold dishes took, waste, the count's adjustment.
  int received = 0;
  int used = 0;
  int wasted = 0;
  int adjusted = 0;

  int get price => paid * 1000000 ~/ micro(bought);
  int get left => received - used - wasted + adjusted;
}

void main() {
  late PilotDay day;
  late Terminal till;
  late Terminal waiter;
  late Menu menu;
  late PosFloor floor;
  late Panel manager;
  late Panel cook;
  late int branch;
  late String businessDate;
  late PaidBill cashBill;
  late String closingCount;
  late DateTime voidedAt;

  final Ingredient rice = Ingredient(
    'Guruch',
    'kg',
    bought: '20',
    paid: 300000,
    minimum: '19',
  );
  final Ingredient meat = Ingredient(
    "Mol go'shti",
    'kg',
    bought: '10',
    paid: 950000,
    minimum: '5',
  );
  final Ingredient carrot = Ingredient(
    'Sabzi',
    'kg',
    bought: '10',
    paid: 50000,
    minimum: '3',
  );
  final Ingredient flour = Ingredient(
    'Un',
    'kg',
    bought: '10',
    paid: 70000,
    minimum: '2',
  );
  final Ingredient tomato = Ingredient(
    'Pomidor',
    'kg',
    bought: '5',
    paid: 60000,
    minimum: '1',
  );
  final Ingredient bread = Ingredient(
    'Non (dona)',
    'piece',
    bought: '40',
    paid: 120000,
    minimum: '10',
  );
  final List<Ingredient> all = <Ingredient>[
    rice,
    meat,
    carrot,
    flour,
    tomato,
    bread,
  ];

  /// The recipes of one portion: [ingredient, net quantity, unit, loss %]. The store room loses the gross quantity
  /// (net ÷ (1 − loss)): 120 g of cleaned carrot at 20 % loss is 150 g from the sack.
  final Map<String, List<(Ingredient, String, String, String, int)>> recipes =
      <String, List<(Ingredient, String, String, String, int)>>{
        'Osh': [
          (rice, '150', 'g', '0', 150000),
          (meat, '100', 'g', '0', 100000),
          (carrot, '120', 'g', '20', 150000),
        ],
        "Lag'mon": [
          (flour, '120', 'g', '0', 120000),
          (meat, '80', 'g', '0', 80000),
          (carrot, '50', 'g', '0', 50000),
        ],
        "Qo'y kabob": [(meat, '90', 'g', '0', 90000)],
        'Achichuk': [(tomato, '150', 'g', '0', 150000)],
        'Non': [(bread, '1', 'piece', '0', 1000000)],
      };

  /// What one portion of [dish] costs: gross quantity × price, in so'm.
  int costOf(String dish) => recipes[dish]!.fold<int>(
    0,
    (int sum, (Ingredient, String, String, String, int) line) =>
        sum + line.$5 * line.$1.price ~/ 1000000,
  );

  /// Sold today, by dish (paid lines only).
  final Map<String, int> sold = <String, int>{};

  int table(String name) =>
      floor.tables.firstWhere((FloorTable t) => t.name == name).id;

  Future<Map<int, Map<String, Object?>>> balances([Panel? who]) async {
    final Map<String, Object?> data = await (who ?? day.owner).object(
      'GET',
      '/v1/owner/stock/balances',
      query: <String, Object?>{'branch_id': branch},
    );
    return <int, Map<String, Object?>>{
      for (final Map<String, Object?> row in asList(data['balances']))
        (row['ingredient_id']! as num).toInt(): row,
    };
  }

  Future<void> expectBalances(String when) async {
    final Map<int, Map<String, Object?>> now = await balances();
    for (final Ingredient i in all) {
      expect(
        micro(now[i.id]!['quantity']),
        i.left,
        reason:
            '$when: ${i.name} = receipts ${i.received} − usage ${i.used} − waste ${i.wasted} + adjust ${i.adjusted}',
      );
    }
  }

  /// A table served and paid: every dish cooked, the bill with 10 % service.
  Future<PaidBill> serve(
    String name,
    int guests,
    List<Dish> dishes,
    List<PosTenderInput> Function(PosMoney total) tenders, {
    Future<PosOrder> Function(PosOrder order)? meanwhile,
  }) async {
    PosOrder order = await waiter.pos.orders.open(
      channel: PosChannel.hall,
      tableId: table(name),
      guestsCount: guests,
      waiterId: waiter.staff!.id,
      items: menu.inputs(dishes),
      send: true,
    );
    if (meanwhile != null) order = await meanwhile(order);
    order = await cookAndServe(waiter, order.uuid);
    order = await waiter.pos.orders.requestBill(
      order.uuid,
      version: order.version,
    );
    final PosMoney subtotal = menu.total(dishes);
    final PaidBill bill = await day.payOrder(
      name,
      order,
      tenders,
      expectTotal: subtotal + subtotal.percent(10),
    );
    await till.pos.billing.closeOrder(order.uuid);
    for (final Dish d in dishes) {
      final int n = d.quantity.milli ~/ 1000;
      sold[d.name] = (sold[d.name] ?? 0) + n;
      for (final (Ingredient, String, String, String, int) line
          in recipes[d.name] ??
              const <(Ingredient, String, String, String, int)>[]) {
        line.$1.used += n * line.$5;
      }
    }
    return bill;
  }

  /// The cook's blind count: opens a count, types [counted] (the expected quantity where nothing is given), sends
  /// it to the manager. Returns the count's uuid.
  Future<String> blindCount(Map<Ingredient, String> counted) async {
    final Map<String, Object?> opened = await cook.object(
      'POST',
      '/v1/owner/stock/counts',
      body: <String, Object?>{'branch_id': branch},
    );
    final String uuid = asMap(opened['count'])['uuid']! as String;
    final Map<String, Object?> typed = await cook.object(
      'PUT',
      '/v1/owner/stock/counts/$uuid/lines',
      body: <String, Object?>{
        'lines': <Map<String, Object?>>[
          for (final Ingredient i in all)
            <String, Object?>{
              'ingredient_id': i.id,
              'quantity': counted[i] ?? (i.left / 1000000).toString(),
              'unit': i.unit,
            },
        ],
      },
    );
    // Blind: the cook's own sheet shows what was typed, never what the books expect
    for (final Map<String, Object?> line in asList(typed['lines'])) {
      expect(line.containsKey('expected'), isFalse, reason: '$line');
      expect(line.containsKey('difference'), isFalse, reason: '$line');
    }
    final Map<String, Object?> sent = await cook.object(
      'POST',
      '/v1/owner/stock/counts/$uuid/submit',
    );
    expect(asMap(sent['count'])['status'], 'submitted');
    // The cook sees neither the review nor the balances, and cannot approve
    for (final (String, String) call in <(String, String)>[
      ('GET', '/v1/owner/stock/counts/$uuid/review'),
      ('POST', '/v1/owner/stock/counts/$uuid/post'),
    ]) {
      expect((await cook.send(call.$1, call.$2)).statusCode, 403);
    }
    expect(
      (await cook.send(
        'GET',
        '/v1/owner/stock/balances',
        query: <String, Object?>{'branch_id': branch},
      )).statusCode,
      403,
    );
    return uuid;
  }

  setUpAll(() async {
    day = await PilotDay.start('stockday', profile: 'restoran');
    branch = day.seed.branchId;
    till = await day.device('till', staffKey: 'cashier');
    waiter = await day.device('waiter1', staffKey: 'waiter1');
    await day.kitchen();
    menu = await day.menu(till);
    floor = await till.pos.floor.load();
    final Map<String, Object?> staff = asMap(day.seed.json['staff']);
    manager = Panel(
      day.config.apiUrl,
      asMap(staff['manager'])['token']! as String,
    );
    cook = Panel(day.config.apiUrl, asMap(staff['cook'])['token']! as String);
    businessDate =
        (await day.owner.object(
              'GET',
              '/v1/owner/reports/day',
            ))['business_date']!
            as String;
  });

  tearDownAll(() async {
    manager.close();
    cook.close();
    await day.dispose();
  });

  group('Ombor bilan to\'liq kun', () {
    test('the owner types the ingredients, their prices and the recipes; limonad stays without a recipe', () async {
      for (final Ingredient i in all) {
        final Map<String, Object?> made = await day.owner.object(
          'POST',
          '/v1/owner/costing/ingredients',
          body: <String, Object?>{'name': i.name, 'base_unit': i.unit},
        );
        i.id = (made['id']! as num).toInt();
        expect(made['price_missing'], isTrue);
        final Map<String, Object?> priced = await day.owner.object(
          'PUT',
          '/v1/owner/costing/ingredients/${i.id}/price',
          body: <String, Object?>{'price': '${i.price}'},
        );
        expect(micro(asMap(priced['ingredient'])['price']), i.price * 1000000);
      }
      for (final MapEntry<
            String,
            List<(Ingredient, String, String, String, int)>
          >
          r
          in recipes.entries) {
        final Map<String, Object?> saved = await day.owner.object(
          'PUT',
          '/v1/owner/costing/recipes/product/${day.seed.product(r.key).productId}',
          body: <String, Object?>{
            'expected_version': 0,
            'yield_quantity': 1,
            'lines': <Map<String, Object?>>[
              for (final (Ingredient, String, String, String, int) line
                  in r.value)
                <String, Object?>{
                  'ingredient_id': line.$1.id,
                  'quantity': line.$2,
                  'unit': line.$3,
                  'loss_percent': line.$4,
                },
            ],
          },
        );
        final Map<String, Object?> recipe = asMap(saved['recipe']);
        expect(recipe['status'], 'ok', reason: r.key);
        expect(
          micro(recipe['unit_cost']),
          costOf(r.key) * 1000000,
          reason: '${r.key}: one portion costs gross quantity × price',
        );
      }
      // Osh: 150 g rice (2 250) + 100 g meat (9 500) + 150 g carrot from the sack (750)
      expect(costOf('Osh'), 12500);
      expect(costOf("Lag'mon"), 8690);
    });

    test(
      'the morning\'s bazaar is a stock-in: the balances and their value',
      () async {
        final Map<String, Object?> saved = await day.owner.object(
          'POST',
          '/v1/owner/stock/receipts',
          body: <String, Object?>{
            'branch_id': branch,
            'note': 'Ertalabki bozor',
            'lines': <Map<String, Object?>>[
              for (final Ingredient i in all)
                <String, Object?>{
                  'ingredient_id': i.id,
                  'quantity': i.bought,
                  'unit': i.unit,
                  'amount': '${i.paid}',
                },
            ],
          },
        );
        expect(money(asMap(saved['receipt'])['total_amount']), som(1550000));
        for (final Ingredient i in all) {
          i.received += micro(i.bought);
        }
        await expectBalances('after the bazaar');
        final Map<int, Map<String, Object?>> now = await balances();
        expect(micro(now[meat.id]!['avg_cost']), 95000 * 1000000);
        expect(money(now[meat.id]!['value']), som(950000));

        // "Kam qoldi" thresholds: nothing is low in the morning
        await day.owner.object(
          'PUT',
          '/v1/owner/stock/thresholds',
          body: <String, Object?>{
            'branch_id': branch,
            'items': <Map<String, Object?>>[
              for (final Ingredient i in all)
                <String, Object?>{
                  'ingredient_id': i.id,
                  'min_quantity': i.minimum,
                  'unit': i.unit,
                },
            ],
          },
        );
        expect(
          (await balances()).values.where((r) => r['low'] == true),
          isEmpty,
        );

        // The scheduler's sweep (every five minutes) has run at least once before the doors open: from its first run
        // on, a cooked plate that is voided is posted as waste
        await artisan(<String>[
          'costing:sweep',
          '--store=${day.seed.storeId}',
          '--sync',
        ]);
        await expectBalances('after the first sweep');
      },
    );

    test('the cook counts the store room blind (the owner allowed it), the manager approves: nothing differs', () async {
      // A cook may not count until the owner allows it
      expect(
        (await cook.send(
          'POST',
          '/v1/owner/stock/counts',
          body: <String, Object?>{'branch_id': branch},
        )).statusCode,
        403,
      );
      await day.owner.object(
        'PUT',
        '/v1/owner/permissions',
        body: <String, Object?>{
          'role': 'cook',
          'permission': 'stock.count',
          'allowed': true,
        },
      );
      final String uuid = await blindCount(const <Ingredient, String>{});
      final Map<String, Object?> review = await manager.object(
        'GET',
        '/v1/owner/stock/counts/$uuid/review',
      );
      for (final Map<String, Object?> line in asList(review['lines'])) {
        expect(micro(line['difference']), 0, reason: '$line');
      }
      final Map<String, Object?> posted = await manager.object(
        'POST',
        '/v1/owner/stock/counts/$uuid/post',
      );
      expect(asMap(posted['count'])['status'], 'posted');
      expect(asMap(posted['count'])['differing_lines'], 0);
      await expectBalances('after the opening count');
      // The next movements belong to the period after this count (the ledger's clock is in seconds)
      await Future<void>.delayed(const Duration(milliseconds: 1200));
    });

    test('the shift opens; the manager buys two more kg of meat', () async {
      await day.openShift(till, som(300000));
      final Map<String, Object?> saved = await manager.object(
        'POST',
        '/v1/owner/stock/receipts',
        body: <String, Object?>{
          'branch_id': branch,
          'note': "Qo'shimcha go'sht",
          'lines': <Map<String, Object?>>[
            <String, Object?>{
              'ingredient_id': meat.id,
              'quantity': '2',
              'unit': 'kg',
              'amount': '190000',
            },
          ],
        },
      );
      // The manager keeps the store room but has no cost permission: no sums come back
      expect(asMap(saved['receipt'])['total_amount'], isNull);
      meat.received += micro('2');
      await expectBalances('after the second receipt');
    });

    test('the hall sells through the day: three tables (cash, card, QR), a cooked plate sent back', () async {
      // 254 000 and 10 %
      cashBill = await serve('Stol 1', 4, <Dish>[
        Dish.of('Osh', 4),
        Dish.of('Achichuk', 2),
        Dish.of('Non', 4),
        Dish.of('Limonad', 2),
      ], (PosMoney t) => <PosTenderInput>[PilotDay.cash(t)]);
      expect(cashBill.bill.total, som(279400));
      // 300 000 and 10 %
      await serve('Stol 2', 3, <Dish>[
        Dish.of("Lag'mon", 3),
        Dish.of("Qo'y kabob", 6),
        Dish.of('Non', 3),
      ], (PosMoney t) => <PosTenderInput>[PilotDay.card(t, '402800000001')]);
      // 150 000 and 10 %; one more osh was sent, cooked and refused by the guest: voided with the manager's PIN
      final PaidBill third = await serve(
        'Stol 3',
        2,
        <Dish>[Dish.of('Osh', 2), Dish.of("Lag'mon", 1), Dish.of('Limonad', 1)],
        (PosMoney t) => <PosTenderInput>[
          PosTenderInput.qr(t, reference: 'QR-OMBOR-1'),
        ],
        meanwhile: (PosOrder order) async {
          PosOrder o = await waiter.pos.orders.addRound(
            order.uuid,
            version: order.version,
            items: menu.inputs(<Dish>[Dish.of('Osh', 1)]),
            send: true,
          );
          final PosOrderItem extra = o.items.last;
          o = await cookAndServe(waiter, o.uuid);
          voidedAt = DateTime.now();
          return day.withManager<PosOrder>(
            (String? token) => waiter.pos.orders.voidItem(
              o.uuid,
              extra.id,
              version: o.version,
              reason: 'Mijoz rad etdi',
              approvalToken: token,
            ),
            at: waiter,
          );
        },
      );
      expect(third.bill.total, som(165000));
      // The refused plate was cooked: its ingredients leave as waste, not as a sale
      for (final (Ingredient, String, String, String, int) line
          in recipes['Osh']!) {
        line.$1.wasted += line.$5;
      }
      expect(sold, <String, int>{
        'Osh': 6,
        'Achichuk': 2,
        'Non': 7,
        'Limonad': 3,
        "Lag'mon": 4,
        "Qo'y kabob": 6,
      });
    });

    test(
      'the sweep runs: the balances dropped by exactly the recipes\' amounts',
      () async {
        // Nothing has left the store room yet: the sale path never touches the ledger
        expect(micro((await balances())[meat.id]!['quantity']), meat.received);
        // The sweep looks at a voided line two minutes after the void (docs/STOCK.md §10): the evening's sweep is
        // later than that, as on a real day
        final Duration settle =
            const Duration(seconds: 125) - DateTime.now().difference(voidedAt);
        if (settle > Duration.zero) await Future<void>.delayed(settle);
        expect(micro((await balances())[rice.id]!['quantity']), rice.received);
        final String out = await artisan(<String>[
          'costing:sweep',
          '--store=${day.seed.storeId}',
          '--sync',
        ]);
        printOnFailure(out);
        // rice 6 × 150 g, meat 6 × 100 + 4 × 80 + 6 × 90 g, carrot 6 × 150 + 4 × 50 g, flour 4 × 120 g, …
        expect(rice.used, 900000);
        expect(meat.used, 1460000);
        expect(carrot.used, 1100000);
        expect(flour.used, 480000);
        expect(tomato.used, 300000);
        expect(bread.used, 7000000);
        await expectBalances('after the sweep');

        // The ledger says the same, row by row: `sale` rows are the usage, the refused plate is `waste`
        for (final Ingredient i in all) {
          final Map<String, Object?> page = await day.owner.object(
            'GET',
            '/v1/owner/stock/movements',
            query: <String, Object?>{
              'branch_id': branch,
              'ingredient_id': i.id,
              'per_page': 200,
            },
          );
          int sum(String kind) => asList(page['movements'])
              .where((Map<String, Object?> m) => m['kind'] == kind)
              .fold<int>(
                0,
                (int s, Map<String, Object?> m) => s + micro(m['quantity']),
              );
          expect(sum('in'), i.received, reason: '${i.name}: in');
          expect(-sum('sale'), i.used, reason: '${i.name}: sale');
          expect(-sum('waste'), i.wasted, reason: '${i.name}: waste');
        }
        // A second sweep takes nothing twice
        await artisan(<String>[
          'costing:sweep',
          '--store=${day.seed.storeId}',
          '--sync',
        ]);
        await expectBalances('after a second sweep');
      },
    );

    test('the manager writes spoiled carrots and dropped bread off; the waste report shows them and the refused plate', () async {
      final Map<String, Object?> spoiled = await manager.object(
        'POST',
        '/v1/owner/stock/writeoffs',
        body: <String, Object?>{
          'branch_id': branch,
          'reason': 'spoiled',
          'lines': <Map<String, Object?>>[
            <String, Object?>{
              'ingredient_id': carrot.id,
              'quantity': '500',
              'unit': 'g',
            },
          ],
        },
      );
      expect(asMap(spoiled['writeoff'])['reason_label'], 'Buzildi');
      carrot.wasted += 500000;
      await manager.object(
        'POST',
        '/v1/owner/stock/writeoffs',
        body: <String, Object?>{
          'branch_id': branch,
          'reason': 'dropped',
          'lines': <Map<String, Object?>>[
            <String, Object?>{
              'ingredient_id': bread.id,
              'quantity': '2',
              'unit': 'piece',
            },
          ],
        },
      );
      bread.wasted += 2000000;
      await expectBalances('after the write-offs');

      final Map<String, Object?> waste = await day.owner.object(
        'GET',
        '/v1/owner/stock/waste',
        query: <String, Object?>{
          'branch_id': branch,
          // Write-offs count by the calendar day in Tashkent, which after midnight is no longer the shift's
          'from': businessDate,
          'to': DateTime.now()
              .toUtc()
              .add(const Duration(hours: 5))
              .toIso8601String()
              .substring(0, 10),
        },
      );
      printOnFailure(jsonEncode(waste));
      // Carrots 0.5 kg × 5 000 + bread 2 × 3 000 + the refused osh at its cost (12 500), each under its reason
      final Map<String, int> byReason = <String, int>{};
      for (final Map<String, Object?> row in asList(waste['ingredients'])) {
        final String reason = row['reason']! as String;
        byReason[reason] = (byReason[reason] ?? 0) + micro(row['amount']);
      }
      expect(byReason, <String, int>{
        'spoiled': 2500 * 1000000,
        'dropped': 6000 * 1000000,
        'voided_cooked': costOf('Osh') * 1000000,
      });
      expect(money(waste['ingredients_amount']), som(21000));
    });

    test('the evening count: the cook counts blind, the manager sees 240 g of meat missing and approves', () async {
      closingCount = await blindCount(<Ingredient, String>{
        meat: '10.2',
        flour: '9.6',
      });
      final Map<String, Object?> review = await manager.object(
        'GET',
        '/v1/owner/stock/counts/$closingCount/review',
      );
      final Map<int, Map<String, Object?>> lines = <int, Map<String, Object?>>{
        for (final Map<String, Object?> l in asList(review['lines']))
          (l['ingredient_id']! as num).toInt(): l,
      };
      for (final Ingredient i in all) {
        expect(micro(lines[i.id]!['expected']), i.left, reason: i.name);
      }
      expect(micro(lines[meat.id]!['difference']), -240000);
      expect(micro(lines[flour.id]!['difference']), 80000);
      expect(asMap(lines[meat.id]!['entered_by'])['id'], day.staff('cook').id);

      final Map<String, Object?> posted = await manager.object(
        'POST',
        '/v1/owner/stock/counts/$closingCount/post',
      );
      expect(asMap(posted['count'])['differing_lines'], 2);
      expect(
        asMap(asMap(posted['count'])['posted_by'])['id'],
        day.staff('manager').id,
      );
      meat.adjusted = -240000;
      flour.adjusted = 80000;
      // stock = receipts − recipe usage − waste + count adjustment, for every ingredient
      await expectBalances('after the evening count');
      expect(meat.left, 10200000);
      expect(rice.left, 18950000);
      expect(carrot.left, 8250000);
      expect(bread.left, 31000000);
    });

    test('the variance report: meat 240 g short (16,4 % of what the recipes took), flour 80 g over', () async {
      final Map<String, Object?> report = await day.owner.object(
        'GET',
        '/v1/owner/stock/counts/$closingCount/variance',
      );
      printOnFailure(jsonEncode(report));
      final Map<int, Map<String, Object?>> rows = <int, Map<String, Object?>>{
        for (final Map<String, Object?> r in asList(report['rows']))
          (r['ingredient_id']! as num).toInt(): r,
      };
      for (final Ingredient i in all) {
        final Map<String, Object?> r = rows[i.id]!;
        expect(r['first_count'], isFalse, reason: i.name);
        expect(
          micro(r['theoretical']),
          i.used,
          reason: '${i.name}: theoretical',
        );
        expect(micro(r['waste']), i.wasted, reason: '${i.name}: waste');
        expect(micro(r['closing']), i.left, reason: '${i.name}: closing');
        expect(
          micro(r['variance']),
          -i.adjusted,
          reason: '${i.name}: variance',
        );
        expect(
          micro(r['actual_usage']),
          micro(r['opening']) + micro(r['receipts']) - i.left,
          reason: '${i.name}: actual usage',
        );
      }
      final Map<String, Object?> m = rows[meat.id]!;
      expect(micro(m['opening']), 10000000);
      expect(micro(m['receipts']), 2000000, reason: 'the second receipt only');
      expect(micro(m['actual_usage']), 1800000);
      expect(m['variance_percent'], '16.4');
      // 0.24 kg × 95 000 short; 0.08 kg × 7 000 over
      expect(money(m['variance_amount']), som(22800));
      final Map<String, Object?> totals = asMap(report['totals']);
      expect(money(totals['shortage_amount']), som(22800));
      expect(money(totals['surplus_amount']), som(560));
    });

    test('rice is under its threshold ("kam qoldi"); limonad is on the list of dishes sold without a recipe', () async {
      final Map<String, Object?> data = await day.owner.object(
        'GET',
        '/v1/owner/stock/balances',
        query: <String, Object?>{'branch_id': branch},
      );
      expect(
        <Object?>[
          for (final Map<String, Object?> r in asList(data['balances']))
            if (r['low'] == true) r['name'],
        ],
        <String>['Guruch'],
      );
      final Map<String, Object?> none = await day.owner.object(
        'GET',
        '/v1/owner/stock/no-recipe',
        query: <String, Object?>{'branch_id': branch},
      );
      printOnFailure(jsonEncode(none));
      expect(
        <Object?>[
          for (final Map<String, Object?> d in asList(none['dishes']))
            d['product_name'],
        ],
        <String>['Limonad'],
      );
    });

    test('a cash refund; X and Z are the day to the so\'m', () async {
      await day.refund(cashBill, som(44000), 'Bir osh sovuq edi');
      expect(day.paid, hasLength(3));
      await day.closeDay(bankTerminal: day.bankSlip());
      // A refund returns money, not food: the store room is as it was
      await artisan(<String>[
        'costing:sweep',
        '--store=${day.seed.storeId}',
        '--sync',
      ]);
      await expectBalances('after Z');
    });

    test('the profit report: revenue, cost = sold × recipe × price, limonad apart as "no recipe"', () async {
      final Map<String, Object?> dayReport = await day.owner.object(
        'GET',
        '/v1/owner/reports/day',
        query: <String, Object?>{'date': businessDate, 'branch_id': branch},
      );
      final Map<String, Object?> sales = asMap(dayReport['sales']);
      // The owner's day report is the shift's Z
      expect(sales['bills'], 3);
      expect(money(sales['received']), day.billsTotal);
      expect(money(sales['received']), som(774400));
      expect(money(sales['refunded']), som(44000));
      expect(money(sales['net']), som(730400));
      expect(money(sales['subtotal']), som(704000));
      expect(money(sales['service_charge']), som(70400));

      final Map<String, Object?> profit = await day.owner.object(
        'GET',
        '/v1/owner/reports/profit',
        query: <String, Object?>{'from': businessDate, 'to': businessDate},
      );
      printOnFailure(jsonEncode(profit));
      final Map<String, Object?> totals = asMap(profit['totals']);
      final int cost = <String>[...recipes.keys]
          .fold<int>(0, (int s, String dish) => s + sold[dish]! * costOf(dish));
      expect(cost, 185660);
      expect(money(totals['revenue']), money(sales['subtotal']));
      expect(money(asMap(totals['uncosted'])['no_recipe']), som(75000));
      expect(money(totals['costed_revenue']), som(629000));
      expect(money(totals['cost']), som(cost));
      expect(money(totals['profit']), som(629000 - cost));
      expect(totals['food_cost_percent'], '29.5');
      expect(totals['coverage_percent'], '89.3');
    });

    test('the nightly report reaches the owner on Telegram: the day, then the profit, then the store room', () async {
      final Response<Object?> settings = await day.owner.send(
        'PUT',
        '/v1/owner/reports/daily-settings',
        body: <String, Object?>{
          'enabled': true,
          'send_time': '23:30',
          'recipients': 'owners',
          'include_profit': true,
          'include_low_stock': true,
        },
      );
      expect(settings.statusCode, 200, reason: '${settings.data}');
      final Map<String, Object?> sent = asMap(
        jsonDecode(
          await phpScript('nightly_report.php', <String>[
            '${day.seed.storeId}',
            businessDate,
          ]),
        ),
      );
      printOnFailure(jsonEncode(sent));
      expect(sent['status'], 'sent', reason: '$sent');
      final List<Map<String, Object?>> messages = asList(sent['messages']);
      String text(int n) => messages[n]['text']! as String;
      expect(messages, hasLength(3));
      // The day report: what the till took, less the refund
      expect(text(0), contains('Rizqim Ombor Restoran'));
      expect(text(0), contains("Tushum: 774 400 so'm"));
      expect(text(0), contains('Naqd 279 400 · Karta 330 000 · QR 165 000'));
      expect(text(0), contains('Qaytarish: 1 ta, 44 000'));
      expect(text(0), contains("O'chirilgan taomlar: 1 ta, 40 000"));
      // The profit message: sold × recipe × price
      expect(text(1), startsWith('Foyda — '));
      expect(text(1), contains("Taxminiy foyda: 443 340 so'm"));
      expect(text(1), contains('Tannarx ulushi 29,5 %'));
      expect(text(1), contains('sotuvning 89,3 %'));
      expect(
        text(1),
        contains("Qolgan 75 000 so'mlik sotuv foydaga qo'shilmagan"),
      );
      // The store room: rice is low, today's write-offs
      expect(text(2), contains('Kam qoldi'));
      expect(text(2), contains('Guruch'));
      expect(text(2), isNot(contains("Mol go'shti")));
      expect(text(2), contains('hisobdan chiqarildi'));
    });
  });
}
