// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'due_orders2.g.dart';

@JsonSerializable()
class DueOrders2 {
  const DueOrders2({
    required this.orderCode,
    required this.deliveryUuid,
    required this.due,
  });

  factory DueOrders2.fromJson(Map<String, Object?> json) =>
      _$DueOrders2FromJson(json);

  @JsonKey(name: 'order_code')
  final String orderCode;
  @JsonKey(name: 'delivery_uuid')
  final String deliveryUuid;
  final String due;

  Map<String, Object?> toJson() => _$DueOrders2ToJson(this);
}
