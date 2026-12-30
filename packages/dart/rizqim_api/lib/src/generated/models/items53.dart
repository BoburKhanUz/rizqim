// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items53.g.dart';

@JsonSerializable()
class Items53 {
  const Items53({required this.orderItemId, required this.quantity});

  factory Items53.fromJson(Map<String, Object?> json) =>
      _$Items53FromJson(json);

  @JsonKey(name: 'order_item_id')
  final int orderItemId;
  final num quantity;

  Map<String, Object?> toJson() => _$Items53ToJson(this);
}
