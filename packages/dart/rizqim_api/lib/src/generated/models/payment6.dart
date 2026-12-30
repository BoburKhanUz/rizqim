// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'payment6.g.dart';

@JsonSerializable()
class Payment6 {
  const Payment6({
    required this.method,
    required this.paid,
    required this.cashToCollect,
    required this.total,
    required this.deliveryFee,
    required this.dueAtPickup,
  });

  factory Payment6.fromJson(Map<String, Object?> json) =>
      _$Payment6FromJson(json);

  final String method;
  final bool paid;
  @JsonKey(name: 'cash_to_collect')
  final String cashToCollect;
  final String total;
  @JsonKey(name: 'delivery_fee')
  final String deliveryFee;
  @JsonKey(name: 'due_at_pickup')
  final String dueAtPickup;

  Map<String, Object?> toJson() => _$Payment6ToJson(this);
}
