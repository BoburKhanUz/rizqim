// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refunds.g.dart';

@JsonSerializable()
class Refunds {
  const Refunds({
    required this.basis,
    required this.refundedOrdersBasis,
    required this.refundedOrders,
    required this.partialCount,
    required this.partialAmount,
  });

  factory Refunds.fromJson(Map<String, Object?> json) =>
      _$RefundsFromJson(json);

  final String basis;
  @JsonKey(name: 'refunded_orders_basis')
  final String refundedOrdersBasis;
  @JsonKey(name: 'refunded_orders')
  final int refundedOrders;
  @JsonKey(name: 'partial_count')
  final int partialCount;
  @JsonKey(name: 'partial_amount')
  final String partialAmount;

  Map<String, Object?> toJson() => _$RefundsToJson(this);
}
