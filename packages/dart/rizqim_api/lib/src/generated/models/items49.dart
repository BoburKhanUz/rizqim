// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items49.g.dart';

@JsonSerializable()
class Items49 {
  const Items49({required this.orderItemId, required this.quantity});

  factory Items49.fromJson(Map<String, Object?> json) =>
      _$Items49FromJson(json);

  @JsonKey(name: 'order_item_id')
  final int orderItemId;
  final num quantity;

  Map<String, Object?> toJson() => _$Items49ToJson(this);
}
