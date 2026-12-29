import 'json.dart';

/// How many orders of the day stand at one status.
class TodayStatus {
  const TodayStatus({
    required this.code,
    required this.label,
    required this.count,
  });

  /// As the server names it; may be one this build does not know: then [label] is shown.
  final String code;
  final String label;
  final int count;
}

/// "Bugun" (`GET /partner/today`): the store's calendar day, the figures of the panel's sales report.
class TodaySummary {
  const TodaySummary({
    required this.day,
    required this.branchId,
    required this.ordersCount,
    required this.deliveredCount,
    required this.canceledCount,
    required this.refundedCount,
    required this.activeCount,
    required this.revenue,
    required this.averageCheck,
    required this.byStatus,
    required this.answeredAlarms,
    required this.missedAlarms,
    required this.answerTime,
    required this.computedAt,
  });

  /// `null` for an answer that lacks a figure: that is a failure, and must never look like a day without orders.
  static TodaySummary? tryParse(Json j) {
    final int? orders = intOf(j['orders_count']);
    final int? delivered = intOf(j['delivered_count']);
    final int? canceled = intOf(j['canceled_count']);
    final int? refunded = intOf(j['refunded_count']);
    final int? active = intOf(j['active_count']);
    final String? revenue = moneyOf(j['revenue']);
    final String? average = moneyOf(j['average_check']);
    final Json? alarm = jsonOf(j['alarm']);
    final int? answered = intOf(alarm?['answered_count']);
    final int? missed = intOf(alarm?['missed_count']);
    final int? seconds = intOf(alarm?['median_seconds']);
    final DateTime? computed = timeOf(j['computed_at']);
    if (orders == null ||
        delivered == null ||
        canceled == null ||
        refunded == null ||
        active == null ||
        revenue == null ||
        average == null ||
        j['by_status'] is! List ||
        answered == null ||
        missed == null ||
        computed == null) {
      return null;
    }
    return TodaySummary(
      day: stringOf(j['date']) ?? '',
      branchId: intOf(j['branch_id']),
      ordersCount: orders,
      deliveredCount: delivered,
      canceledCount: canceled,
      refundedCount: refunded,
      activeCount: active,
      revenue: revenue,
      averageCheck: average,
      byStatus: List<TodayStatus>.unmodifiable(<TodayStatus>[
        for (final Json s in jsonListOf(j['by_status']))
          TodayStatus(
            code: stringOf(s['status']) ?? '',
            label: stringOf(s['label']) ?? '',
            count: intOf(s['count']) ?? 0,
          ),
      ]),
      answeredAlarms: answered,
      missedAlarms: missed,
      answerTime: seconds == null ? null : Duration(seconds: seconds),
      computedAt: computed,
    );
  }

  /// `YYYY-MM-DD`, the store's day.
  final String day;

  /// `null`: every branch of the store.
  final int? branchId;
  final int ordersCount;
  final int deliveredCount;

  /// With the rejected ones.
  final int canceledCount;
  final int refundedCount;
  final int activeCount;

  /// The total of the delivered orders, the server's decimal string (`"2975000.00"`).
  final String revenue;
  final String averageCheck;

  /// In the order of an order's life; only what there is.
  final List<TodayStatus> byStatus;
  final int answeredAlarms;

  /// Nobody answered, or later than five minutes (such an answer is in [answeredAlarms] too).
  final int missedAlarms;

  /// The median; `null`: nobody answered an alarm yet.
  final Duration? answerTime;

  /// The figures are of then: up to a minute old.
  final DateTime computedAt;

  /// Nobody ordered anything yet.
  bool get isEmpty => ordersCount == 0;
}
