import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

/// "Bugun": the figures as the server has them, for one branch or for all the person works in.
void main() {
  final PartnerFixtures fixtures = PartnerFixtures();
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

  group('the model', () {
    test('every figure of the contract, money to the letter', () {
      final TodaySummary t = TodaySummary.tryParse(fixtures.data('today'))!;
      expect(t.day, '2027-01-15');
      expect(t.branchId, 12);
      expect(t.ordersCount, 42);
      expect(t.deliveredCount, 35);
      expect(t.canceledCount, 3);
      expect(t.refundedCount, 1);
      expect(t.activeCount, 3);
      expect(t.revenue, '2975000.00');
      expect(t.averageCheck, '85000.00');
      expect(
        t.byStatus.map((TodayStatus s) => '${s.code} ${s.label} ${s.count}'),
        <String>[
          'new Yangi 1',
          'preparing Tayyorlanmoqda 2',
          'delivered Yetkazildi 35',
          'canceled Bekor qilindi 2',
          'rejected Rad etildi 1',
          'refunded Qaytarildi 1',
        ],
      );
      expect(t.answeredAlarms, 19);
      expect(t.missedAlarms, 2);
      expect(t.answerTime, const Duration(seconds: 38));
      expect(t.computedAt, DateTime.utc(2027, 1, 15, 7, 59, 20));
      expect(t.isEmpty, isFalse);
      expect(
        TodaySummary.tryParse(fixtures.data('today.all_branches'))!.revenue,
        '100000.01',
      );
    });

    test('nobody answered an alarm: no time, not zero seconds', () {
      final TodaySummary t = TodaySummary.tryParse(
        fixtures.data('today.empty'),
      )!;
      expect(t.isEmpty, isTrue);
      expect(t.answerTime, isNull);
      expect(t.byStatus, isEmpty);
    });

    test('an answer without its figures is no empty day', () {
      expect(TodaySummary.tryParse(const <String, Object?>{}), isNull);
      for (final String key in <String>[
        'orders_count',
        'canceled_count',
        'refunded_count',
        'revenue',
        'average_check',
        'by_status',
        'alarm',
        'computed_at',
      ]) {
        final Map<String, Object?> d = fixtures.data('today')..remove(key);
        expect(TodaySummary.tryParse(d), isNull, reason: key);
      }
    });

    test('a status no build knows keeps its label', () {
      final Map<String, Object?> d = fixtures.data('today')
        ..['by_status'] = <Object?>[
          <String, Object?>{
            'status': 'teleporting',
            'label': 'Uchmoqda',
            'count': 4,
          },
          'nonsense',
        ];
      final TodayStatus s = TodaySummary.tryParse(d)!.byStatus.single;
      expect((s.code, s.label, s.count), ('teleporting', 'Uchmoqda', 4));
    });
  });

  group('from the server', () {
    test('one branch, or every one without a branch', () async {
      server.addBranch(id: 13);
      server
        ..addOrder(status: OrderStatus.delivered, total: '50000.01')
        ..addOrder(
          branchId: 13,
          status: OrderStatus.delivered,
          total: '50000.00',
        )
        ..addOrder(branchId: 13, status: OrderStatus.rejected);
      await server.signIn(data, staffId: 30);
      final TodaySummary all = await data.today.load();
      expect(all.branchId, isNull);
      expect(all.ordersCount, 3);
      expect(all.revenue, '100000.01');
      // Half a tiyin goes up
      expect(all.averageCheck, '50000.01');
      expect(all.canceledCount, 1);
      final TodaySummary one = await data.today.load(branchId: 13);
      expect(one.branchId, 13);
      expect(one.revenue, '50000.00');
      expect(
        server.requestsTo('/partner/today').map((dynamic o) => o.uri.query),
        <String>['', 'branch_id=13'],
      );
    });

    test('a person of one branch gets it without asking; another is not '
        'found', () async {
      server.addBranch(id: 13);
      await server.signIn(data);
      expect((await data.today.load()).branchId, 12);
      final PartnerException e = await failure(data.today.load(branchId: 13));
      expect(e.reason, PartnerRefusal.notFound);
    });

    test('without reports.view: refused', () async {
      server.staff[31]!.permissions = <String>{'orders.view', 'orders.manage'};
      await server.signIn(data);
      expect(data.session.can(PartnerPermission.reportsView), isFalse);
      expect((await failure(data.today.load())).isForbidden, isTrue);
    });

    test('the alarms of the day: answered, answered late, missed', () async {
      final FakeOrder quick = server.addOrder();
      server
        ..advance(const Duration(seconds: 20))
        ..acceptBy(quick.uuid, 31);
      final FakeOrder late = server.addOrder();
      server
        ..advance(const Duration(minutes: 6))
        ..acceptBy(late.uuid, 31);
      server
        ..addOrder()
        ..advance(const Duration(minutes: 11));
      await server.signIn(data);
      final TodaySummary t = await data.today.load();
      expect(t.answeredAlarms, 2);
      expect(t.missedAlarms, 2);
      expect(t.answerTime, const Duration(seconds: 190));
    });

    test('yesterday is another day by the clock of the store', () async {
      server.addOrder(status: OrderStatus.delivered);
      server.advance(const Duration(hours: 11)); // midnight there
      await server.signIn(data);
      final TodaySummary t = await data.today.load();
      expect(t.day, '2027-01-16');
      expect(t.isEmpty, isTrue);
    });

    test('the fake answers in the shape of the contract', () async {
      server.addOrder(status: OrderStatus.delivered);
      await server.signIn(data);
      await data.today.load();
      final Map<String, Object?> d = await _raw(data, '/v1/partner/today');
      final Map<String, Object?> contract = fixtures.data('today');
      expect(d.keys, contract.keys);
      expect(
        (d['alarm']! as Map<String, Object?>).keys,
        (contract['alarm']! as Map<String, Object?>).keys,
      );
      expect(
        ((d['by_status']! as List<Object?>).first! as Map<String, Object?>)
            .keys,
        <String>['status', 'label', 'count'],
      );
    });

    test('up to a minute old, and it says from when', () async {
      await server.signIn(data);
      final DateTime first = server.now;
      expect((await data.today.load()).computedAt, first);
      server
        ..addOrder()
        ..advance(const Duration(seconds: 40));
      final TodaySummary kept = await data.today.load();
      expect((kept.ordersCount, kept.computedAt), (0, first));
      server.advance(const Duration(seconds: 21));
      final TodaySummary fresh = await data.today.load();
      expect((fresh.ordersCount, fresh.computedAt), (1, server.now));
    });

    test('an answer that is not the summary is a failure', () async {
      await server.signIn(data);
      server.override = (dynamic o) =>
          (o.uri.path as String).endsWith('/partner/today')
          ? const FakeResponse(200, <String, Object?>{
              'success': true,
              'message': 'OK',
              'data': <String, Object?>{},
            })
          : null;
      expect((await failure(data.today.load())).failure, ApiFailure.unexpected);
    });
  });
}

Future<Map<String, Object?>> _raw(PartnerData data, String path) async =>
    ((await data.client.dio.get<Object?>(path)).data!
            as Map<String, Object?>)['data']!
        as Map<String, Object?>;
