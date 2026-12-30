// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'payment7.g.dart';

@JsonSerializable()
class Payment7 {
  const Payment7({
    required this.method,
    required this.paid,
    required this.cashToCollect,
    required this.total,
    required this.deliveryFee,
    required this.dueAtPickup,
  });

  factory Payment7.fromJson(Map<String, Object?> json) =>
      _$Payment7FromJson(json);

  final String method;
  final bool paid;
  @JsonKey(name: 'cash_to_collect')
  final String cashToCollect;
  final String total;
  @JsonKey(name: 'delivery_fee')
  final String deliveryFee;
  @JsonKey(name: 'due_at_pickup')
  final String dueAtPickup;

  Map<String, Object?> toJson() => _$Payment7ToJson(this);
}
