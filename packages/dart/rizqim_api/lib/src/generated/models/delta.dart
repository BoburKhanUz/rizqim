// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'orders_count.dart';
import 'delivered_count.dart';
import 'revenue.dart';
import 'average_check.dart';

part 'delta.g.dart';

@JsonSerializable()
class Delta {
  const Delta({
    required this.ordersCount,
    required this.deliveredCount,
    required this.revenue,
    required this.averageCheck,
    required this.cancelRatePoints,
  });

  factory Delta.fromJson(Map<String, Object?> json) => _$DeltaFromJson(json);

  @JsonKey(name: 'orders_count')
  final OrdersCount ordersCount;
  @JsonKey(name: 'delivered_count')
  final DeliveredCount deliveredCount;
  final Revenue revenue;
  @JsonKey(name: 'average_check')
  final AverageCheck averageCheck;
  @JsonKey(name: 'cancel_rate_points')
  final String? cancelRatePoints;

  Map<String, Object?> toJson() => _$DeltaToJson(this);
}
