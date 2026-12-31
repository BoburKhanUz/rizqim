// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'box.dart';
import 'variants3.dart';
import 'existing.dart';

part 'items12.g.dart';

@JsonSerializable()
class Items12 {
  const Items12({
    required this.key,
    required this.photo,
    required this.box,
    required this.name,
    required this.heading,
    required this.categoryId,
    required this.variants,
    required this.existing,
  });

  factory Items12.fromJson(Map<String, Object?> json) =>
      _$Items12FromJson(json);

  final String key;
  final int photo;
  final Box? box;
  final String name;
  final String heading;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  final List<Variants3> variants;
  final Existing? existing;

  Map<String, Object?> toJson() => _$Items12ToJson(this);
}
