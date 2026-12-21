// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'orders_count3.dart';
import 'delivered_count3.dart';
import 'canceled_count.dart';
import 'refunded_count.dart';
import 'active_count.dart';
import 'revenue3.dart';
import 'average_check3.dart';

part 'delta3.g.dart';

@JsonSerializable()
class Delta3 {
  const Delta3({
    required this.ordersCount,
    required this.deliveredCount,
    required this.canceledCount,
    required this.refundedCount,
    required this.activeCount,
    required this.revenue,
    required this.averageCheck,
  });

  factory Delta3.fromJson(Map<String, Object?> json) => _$Delta3FromJson(json);

  @JsonKey(name: 'orders_count')
  final OrdersCount3 ordersCount;
  @JsonKey(name: 'delivered_count')
  final DeliveredCount3 deliveredCount;
  @JsonKey(name: 'canceled_count')
  final CanceledCount canceledCount;
  @JsonKey(name: 'refunded_count')
  final RefundedCount refundedCount;
  @JsonKey(name: 'active_count')
  final ActiveCount activeCount;
  final Revenue3 revenue;
  @JsonKey(name: 'average_check')
  final AverageCheck3 averageCheck;

  Map<String, Object?> toJson() => _$Delta3ToJson(this);
}
