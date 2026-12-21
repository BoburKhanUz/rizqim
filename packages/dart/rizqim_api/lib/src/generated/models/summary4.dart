// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'summary4.g.dart';

@JsonSerializable()
class Summary4 {
  const Summary4({
    required this.active,
    required this.newValue,
    required this.returning,
    required this.repeatRate,
    required this.deliveredOrders,
    required this.frequency,
    required this.revenue,
    required this.newRevenue,
    required this.returningRevenue,
    required this.partiallyRefunded,
  });

  factory Summary4.fromJson(Map<String, Object?> json) =>
      _$Summary4FromJson(json);

  final int active;

  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  /// The name has been replaced because it contains a keyword. Original name: `new`.
  @JsonKey(name: 'new')
  final int? newValue;
  final int? returning;
  @JsonKey(name: 'repeat_rate')
  final String? repeatRate;
  @JsonKey(name: 'delivered_orders')
  final int deliveredOrders;
  final String? frequency;
  final String revenue;
  @JsonKey(name: 'new_revenue')
  final String? newRevenue;
  @JsonKey(name: 'returning_revenue')
  final String? returningRevenue;
  @JsonKey(name: 'partially_refunded')
  final String partiallyRefunded;

  Map<String, Object?> toJson() => _$Summary4ToJson(this);
}
