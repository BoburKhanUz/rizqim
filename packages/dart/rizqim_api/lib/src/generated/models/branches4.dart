// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'delta.dart';

part 'branches4.g.dart';

@JsonSerializable()
class Branches4 {
  const Branches4({
    required this.branchId,
    required this.name,
    required this.ordersCount,
    required this.deliveredCount,
    required this.canceledCount,
    required this.cancelRate,
    required this.revenue,
    required this.averageCheck,
    required this.averagePrepSeconds,
    required this.averageDeliverySeconds,
    required this.delta,
  });

  factory Branches4.fromJson(Map<String, Object?> json) =>
      _$Branches4FromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  final String? name;
  @JsonKey(name: 'orders_count')
  final int ordersCount;
  @JsonKey(name: 'delivered_count')
  final int deliveredCount;
  @JsonKey(name: 'canceled_count')
  final int canceledCount;
  @JsonKey(name: 'cancel_rate')
  final String? cancelRate;
  final String revenue;
  @JsonKey(name: 'average_check')
  final String averageCheck;
  @JsonKey(name: 'average_prep_seconds')
  final int? averagePrepSeconds;
  @JsonKey(name: 'average_delivery_seconds')
  final int? averageDeliverySeconds;
  final Delta? delta;

  Map<String, Object?> toJson() => _$Branches4ToJson(this);
}
