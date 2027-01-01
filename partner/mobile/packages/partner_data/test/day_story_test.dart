import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

/// "Kechagi kun": what the server says of yesterday, and what this build makes of a newer server's words.
void main() {
  final PartnerFixtures fixtures = PartnerFixtures();

  Map<String, Object?> compared() => fixtures.data('day_story');
  DayStory parsed(Map<String, Object?> d) => DayStory.tryParse(d)!;
  List<Map<String, Object?>> reasonsOf(Map<String, Object?> d) =>
      (d['reasons']! as List<Object?>).cast<Map<String, Object?>>();
  BigInt tiyin(String money) =>
      BigInt.parse(money.replaceFirst('.', '').padLeft(3, '0'));
  void addsUp(DayStory s) => expect(
    s.reasons.fold(
      tiyin(s.other!),
      (BigInt sum, DayStoryReason r) => sum + tiyin(r.amount),
    ),
    tiyin(s.difference!),
  );

  group('the model', () {
    test('a day compared, to the letter', () {
      final DayStory s = parsed(compared());
      expect(s.date, '2027-01-14');
      expect(s.state, DayStoryState.compared);
      expect(s.isProfit, isTrue);
      expect(s.value, '4120000.00');
      expect(s.coveragePercent, isNull);
      expect(s.isPartCompared, isFalse);
      expect(s.refunded, isNull);
      expect(s.baseDate, '2027-01-07');
      expect(s.difference, '-970000.00');
      expect(s.direction, DayStoryDirection.down);
      expect(s.other, '-25000.00');
      expect(s.hasNewerReasons, isFalse);
      expect(s.reasons.map((DayStoryReason r) => r.kind), <DayStoryKind>[
        DayStoryKind.soldOut,
        DayStoryKind.discount,
        DayStoryKind.ingredientPrice,
        DayStoryKind.channelOrders,
      ]);
      final DayStoryReason sold = s.reasons.first;
      expect(
        (sold.name, sold.branch, sold.at, sold.baseQuantity, sold.unit),
        ("Lag'mon", 'Chilonzor', '14:10', 22, 'piece'),
      );
      expect(sold.isLoss, isTrue);
      expect(s.reasons.last.isLoss, isFalse);
      expect((s.reasons.last.count, s.reasons.last.baseCount), (31, 25));
      addsUp(s);
    });

    test('the states without a comparison', () {
      final DayStory open = parsed(fixtures.data('day_story.open'));
      expect((open.state, open.value), (DayStoryState.open, null));
      // "0.00" is no figure of a day
      final DayStory none = parsed(fixtures.data('day_story.no_sales'));
      expect((none.state, none.value), (DayStoryState.noSales, null));
      final DayStory base = parsed(fixtures.data('day_story.base_open'));
      expect(
        (base.state, base.value, base.baseDate, base.difference),
        (DayStoryState.baseOpen, '4120000.00', '2027-01-07', null),
      );
      expect((base.coveragePercent, base.refunded), (86.5, '250000.00'));
      expect(base.isHoliday, isTrue);
      expect(base.direction, DayStoryDirection.none);
    });

    test('an answer without its day or its figure is a failure', () {
      expect(DayStory.tryParse(const <String, Object?>{}), isNull);
      for (final String key in <String>['date', 'value']) {
        expect(DayStory.tryParse(compared()..remove(key)), isNull, reason: key);
      }
      expect(DayStory.tryParse(compared()..['value'] = 'much'), isNull);
    });

    test('a reason of a newer server goes to the rest, and the sums still add '
        'up', () {
      for (final (int, String, Object?) change in <(int, String, Object?)>[
        (0, 'kind', 'rain'),
        (0, 'unit', 'dozen'),
        (1, 'kind', null),
        (3, 'channel', 'drive_in'),
        (3, 'amount', null),
      ]) {
        final Map<String, Object?> d = compared();
        reasonsOf(d)[change.$1][change.$2] = change.$3;
        final DayStory s = parsed(d);
        expect(s.reasons, hasLength(3), reason: '$change');
        expect(s.hasNewerReasons, isTrue);
        addsUp(s);
      }
      final Map<String, Object?> d = compared();
      for (final Map<String, Object?> r in reasonsOf(d)) {
        r['kind'] = 'rain';
      }
      d['difference'] = '-970000.05';
      expect(parsed(d).reasons, isEmpty);
      expect(parsed(d).other, '-970000.05');
    });

    test('a state, a direction or a mode no build knows claims nothing', () {
      final DayStory s = parsed(compared()..['state'] = 'forecast');
      expect((s.state, s.value), (DayStoryState.unknown, '4120000.00'));
      expect((s.difference, s.direction), (null, DayStoryDirection.none));
      expect(s.reasons, isEmpty);
      expect(
        DayStory.tryParse(
          fixtures.data('day_story.open')..['state'] = 'forecast',
        ),
        isNull,
      );
      expect(
        parsed(compared()..['direction'] = 'sideways').direction,
        DayStoryDirection.none,
      );
      // "Foyda" only when the server says so
      expect(parsed(compared()..['mode'] = 'turnover').isProfit, isFalse);
      // Compared with nothing that can be named
      expect(parsed(compared()..['base_date'] = null).difference, isNull);
    });
  });

  group('from the server', () {
    late FakePartnerServer server;
    late PartnerData data;

    setUp(() {
      server = FakePartnerServer();
      data = server.data();
      addTearDown(data.dispose);
    });

    Future<PartnerException> failure(Future<Object?> request) async {
      try {
        await request;
      } on PartnerException catch (e) {
        return e;
      }
      fail('it was answered');
    }

    test(
      "the store's or one branch's, with the day left to the server",
      () async {
        server
          ..addBranch(id: 13)
          ..dayStory.tell(compared())
          ..dayStory.tell(fixtures.data('day_story.open'), branchId: 13);
        await server.signIn(data, staffId: 30);
        expect((await data.today.yesterday()).value, '4120000.00');
        expect(
          (await data.today.yesterday(branchId: 13)).state,
          DayStoryState.open,
        );
        expect(
          (await data.today.yesterday(branchId: 12)).state,
          DayStoryState.noSales,
        );
        expect(
          server.requestsTo('/day-story').map((dynamic o) => o.uri.query),
          <String>['', 'branch_id=13', 'branch_id=12'],
        );
        // 04:59 in the store: the day before is not over yet. At five yesterday is another day
        server.advance(const Duration(hours: 15, minutes: 59));
        expect((await data.today.yesterday()).date, '2027-01-14');
        server.advance(const Duration(minutes: 1));
        final DayStory next = await data.today.yesterday();
        expect((next.date, next.state), ('2027-01-15', DayStoryState.noSales));
      },
    );

    test('a manager without costs gets the takings, of their branch', () async {
      server.dayStory.tell(
        compared(),
        branchId: 12,
        withoutCosts: fixtures.data('day_story.revenue'),
      );
      await server.signIn(data);
      expect((await data.today.yesterday()).isProfit, isFalse);
      server.staff[31]!.permissions = <String>{
        ...server.staff[31]!.permissions,
        'costs.view',
      };
      expect((await data.today.yesterday()).isProfit, isTrue);
    });

    test('refusals', () async {
      server
        ..addBranch(id: 13)
        ..addStore(id: 8)
        ..addBranch(id: 80, storeId: 8);
      await server.signIn(data);
      expect(
        (await failure(data.today.yesterday(branchId: 13))).isForbidden,
        isTrue,
      );
      expect(
        (await failure(data.today.yesterday(branchId: 80))).statusCode,
        404,
      );
      server.staff[31]!.permissions = <String>{'orders.view', 'orders.manage'};
      expect((await failure(data.today.yesterday())).isForbidden, isTrue);
    });

    test('an answer that is not the server\'s', () async {
      await server.signIn(data);
      server.fault('/day-story', kind: FaultKind.html, status: 200);
      expect(
        (await failure(data.today.yesterday())).failure,
        ApiFailure.unexpected,
      );
    });
  });
}
