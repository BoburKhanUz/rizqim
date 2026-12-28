// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'payment4.g.dart';

@JsonSerializable()
class Payment4 {
  const Payment4({
    required this.method,
    required this.paid,
    required this.cashToCollect,
    required this.total,
    required this.deliveryFee,
    required this.dueAtPickup,
  });

  factory Payment4.fromJson(Map<String, Object?> json) =>
      _$Payment4FromJson(json);

  final String method;
  final bool paid;
  @JsonKey(name: 'cash_to_collect')
  final String cashToCollect;
  final String total;
  @JsonKey(name: 'delivery_fee')
  final String deliveryFee;
  @JsonKey(name: 'due_at_pickup')
  final String dueAtPickup;

  Map<String, Object?> toJson() => _$Payment4ToJson(this);
}
