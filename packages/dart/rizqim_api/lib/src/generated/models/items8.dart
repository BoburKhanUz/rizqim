// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'items8.g.dart';

@JsonSerializable()
class Items8 {
  const Items8({required this.productId, required this.targetSeconds});

  factory Items8.fromJson(Map<String, Object?> json) => _$Items8FromJson(json);

  @JsonKey(name: 'product_id')
  final int productId;
  @JsonKey(name: 'target_seconds')
  final int? targetSeconds;

  Map<String, Object?> toJson() => _$Items8ToJson(this);
}
