// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data441.g.dart';

@JsonSerializable()
class Data441 {
  const Data441({
    required this.orderUuid,
    required this.shortCode,
    required this.amount,
    required this.orderTotal,
    required this.orderType,
    required this.customerName,
    required this.decidedAt,
  });

  factory Data441.fromJson(Map<String, Object?> json) =>
      _$Data441FromJson(json);

  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  @JsonKey(name: 'short_code')
  final String? shortCode;
  final String amount;
  @JsonKey(name: 'order_total')
  final String orderTotal;
  @JsonKey(name: 'order_type')
  final String orderType;
  @JsonKey(name: 'customer_name')
  final String? customerName;
  @JsonKey(name: 'decided_at')
  final String? decidedAt;

  Map<String, Object?> toJson() => _$Data441ToJson(this);
}
