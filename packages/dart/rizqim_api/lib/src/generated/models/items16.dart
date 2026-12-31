// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'variants7.dart';

part 'items16.g.dart';

@JsonSerializable()
class Items16 {
  const Items16({
    required this.key,
    required this.name,
    required this.categoryId,
    required this.variants,
  });

  factory Items16.fromJson(Map<String, Object?> json) =>
      _$Items16FromJson(json);

  final String key;
  final String name;
  @JsonKey(name: 'category_id')
  final int categoryId;
  final List<Variants7> variants;

  Map<String, Object?> toJson() => _$Items16ToJson(this);
}
