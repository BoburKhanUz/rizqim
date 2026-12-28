import 'package:dio/dio.dart' show RequestOptions;
import 'package:rizqim_core/rizqim_core.dart' show OrderStatus;

import '../models/enums.dart';
import '../models/json.dart';
import 'fake_partner_server.dart';

/// `GET /partner/today` of [FakePartnerServer], from its orders and alarms (docs/PHASE8_PLAN.md 6.8, '"Bugun"').
class FakeToday {
  FakeToday(this._server);

  final FakePartnerServer _server;

  /// Kept for a minute by store, branch and day.
  final Map<String, ({DateTime at, Json data})> _kept =
      <String, ({DateTime at, Json data})>{};

  static const Duration _zone = Duration(hours: 5);
  static const Duration kept = Duration(seconds: 60);

  /// `null`: not this route.
  FakeResponse? answer(RequestOptions o, FakeStaff me, String path) {
    if (path != '/partner/today' || o.method != 'GET') return null;
    FakeResponse fixture(String name) => FakeResponse(
      _server.fixtures.status(name),
      _server.fixtures.response(name),
    );
    if (!me.permissions.contains('reports.view')) {
      return fixture('error.403.forbidden');
    }
    final int? asked = intOf(o.uri.queryParameters['branch_id']);
    if (asked != null &&
        (_server.branches[asked]?.storeId != me.storeId ||
            !me.inBranch(asked))) {
      return fixture('pause.start.404.not_found');
    }
    final int? branch = asked ?? me.branchId;
    final DateTime now = _server.now;
    final String day = _day(now);
    final String key = '${me.storeId}-$branch-$day';
    final DateTime? last = _kept[key]?.at;
    if (last == null || now.difference(last) >= kept) {
      _kept[key] = (at: now, data: _compute(me.storeId, branch, day));
    }
    return FakeResponse(200, <String, Object?>{
      'success': true,
      'message': 'OK',
      'data': <String, Object?>{
        ..._kept[key]!.data,
        'computed_at': _kept[key]!.at.toIso8601String(),
        'server_time': now.toIso8601String(),
      },
    });
  }

  /// The store's calendar day.
  static String _day(DateTime t) =>
      t.toUtc().add(_zone).toIso8601String().substring(0, 10);

  Json _compute(int store, int? branch, String day) {
    final List<FakeOrder> orders = <FakeOrder>[
      for (final FakeOrder o in _server.orders.values)
        if (o.storeId == store &&
            (branch == null || o.branchId == branch) &&
            _day(o.createdAt) == day)
          o,
    ];
    int count(bool Function(OrderStatus s) which) =>
        orders.where((FakeOrder o) => which(o.status)).length;
    int revenue = 0;
    for (final FakeOrder o in orders) {
      if (o.status == OrderStatus.delivered) revenue += _tiyin(o.total);
    }
    final int delivered = count((OrderStatus s) => s == OrderStatus.delivered);
    final List<int> seconds = <int>[];
    int missed = 0;
    for (final FakeAlert a in _server.alerts.values) {
      if (a.order.storeId != store ||
          branch != null && a.order.branchId != branch ||
          _day(a.startedAt) != day) {
        continue;
      }
      final DateTime? at = a.ackedAt;
      final int? took = at?.difference(a.startedAt).inSeconds;
      if (a.state == AlertState.acked && took != null) seconds.add(took);
      if (a.state == AlertState.expired ||
          a.state == AlertState.acked && (took ?? 0) > 300) {
        missed++;
      }
    }
    return <String, Object?>{
      'date': day,
      'branch_id': branch,
      'orders_count': orders.length,
      'delivered_count': delivered,
      'canceled_count': count((OrderStatus s) => s.isCancellation),
      'refunded_count': count((OrderStatus s) => s == OrderStatus.refunded),
      'active_count': count(
        (OrderStatus s) => !s.isFinal && s != OrderStatus.delivered,
      ),
      'revenue': _money(revenue),
      'average_check': _money(
        delivered == 0 ? 0 : (2 * revenue + delivered) ~/ (2 * delivered),
      ),
      'by_status': <Json>[
        for (final OrderStatus s in OrderStatus.values)
          if (count((OrderStatus x) => x == s) case final int n when n > 0)
            <String, Object?>{
              'status': s.wire,
              'label': s.staffLabel,
              'count': n,
            },
      ],
      'alarm': <String, Object?>{
        'answered_count': seconds.length,
        'missed_count': missed,
        'median_seconds': _median(seconds),
      },
    };
  }

  static int? _median(List<int> values) {
    if (values.isEmpty) return null;
    values.sort();
    final int half = values.length ~/ 2;
    return values.length.isOdd
        ? values[half]
        : ((values[half - 1] + values[half]) / 2).round();
  }

  static int _tiyin(String money) {
    final List<String> parts = money.split('.');
    return int.parse(parts.first) * 100 +
        (parts.length > 1 ? int.parse(parts[1].padRight(2, '0')) : 0);
  }

  static String _money(int tiyin) =>
      '${tiyin ~/ 100}.${(tiyin % 100).toString().padLeft(2, '0')}';
}
