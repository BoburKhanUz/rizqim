// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'orders_count2.dart';
import 'delivered_count2.dart';
import 'revenue2.dart';
import 'average_check2.dart';

part 'delta2.g.dart';

@JsonSerializable()
class Delta2 {
  const Delta2({
    required this.ordersCount,
    required this.deliveredCount,
    required this.revenue,
    required this.averageCheck,
    required this.cancelRatePoints,
  });

  factory Delta2.fromJson(Map<String, Object?> json) => _$Delta2FromJson(json);

  @JsonKey(name: 'orders_count')
  final OrdersCount2 ordersCount;
  @JsonKey(name: 'delivered_count')
  final DeliveredCount2 deliveredCount;
  final Revenue2 revenue;
  @JsonKey(name: 'average_check')
  final AverageCheck2 averageCheck;
  @JsonKey(name: 'cancel_rate_points')
  final String? cancelRatePoints;

  Map<String, Object?> toJson() => _$Delta2ToJson(this);
}
