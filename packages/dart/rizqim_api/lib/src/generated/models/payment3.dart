// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'payment3.g.dart';

@JsonSerializable()
class Payment3 {
  const Payment3({
    required this.method,
    required this.paid,
    required this.cashToCollect,
    required this.total,
    required this.deliveryFee,
    required this.dueAtPickup,
  });

  factory Payment3.fromJson(Map<String, Object?> json) =>
      _$Payment3FromJson(json);

  final String method;
  final bool paid;
  @JsonKey(name: 'cash_to_collect')
  final String cashToCollect;
  final String total;
  @JsonKey(name: 'delivery_fee')
  final String deliveryFee;
  @JsonKey(name: 'due_at_pickup')
  final String dueAtPickup;

  Map<String, Object?> toJson() => _$Payment3ToJson(this);
}
