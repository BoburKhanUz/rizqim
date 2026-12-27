// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items44.g.dart';

@JsonSerializable()
class Items44 {
  const Items44({required this.orderItemId, required this.quantity});

  factory Items44.fromJson(Map<String, Object?> json) =>
      _$Items44FromJson(json);

  @JsonKey(name: 'order_item_id')
  final int orderItemId;
  final num quantity;

  Map<String, Object?> toJson() => _$Items44ToJson(this);
}
