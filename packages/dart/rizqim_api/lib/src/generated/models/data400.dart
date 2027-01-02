// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_status2.dart';
import 'alarm11.dart';

part 'data400.g.dart';

@JsonSerializable()
class Data400 {
  const Data400({
    required this.date,
    required this.branchId,
    required this.ordersCount,
    required this.deliveredCount,
    required this.canceledCount,
    required this.refundedCount,
    required this.activeCount,
    required this.revenue,
    required this.averageCheck,
    required this.byStatus,
    required this.alarm,
    required this.computedAt,
    required this.serverTime,
  });

  factory Data400.fromJson(Map<String, Object?> json) =>
      _$Data400FromJson(json);

  final String date;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  @JsonKey(name: 'orders_count')
  final int ordersCount;
  @JsonKey(name: 'delivered_count')
  final int deliveredCount;
  @JsonKey(name: 'canceled_count')
  final int canceledCount;
  @JsonKey(name: 'refunded_count')
  final int refundedCount;
  @JsonKey(name: 'active_count')
  final int activeCount;
  final String revenue;
  @JsonKey(name: 'average_check')
  final String averageCheck;
  @JsonKey(name: 'by_status')
  final List<ByStatus2> byStatus;
  final Alarm11 alarm;
  @JsonKey(name: 'computed_at')
  final String computedAt;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data400ToJson(this);
}
