// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items60.g.dart';

@JsonSerializable()
class Items60 {
  const Items60({required this.orderItemId, required this.quantity});

  factory Items60.fromJson(Map<String, Object?> json) =>
      _$Items60FromJson(json);

  @JsonKey(name: 'order_item_id')
  final int orderItemId;
  final num quantity;

  Map<String, Object?> toJson() => _$Items60ToJson(this);
}
