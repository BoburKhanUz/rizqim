// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'box2.dart';
import 'variants4.dart';
import 'existing2.dart';

part 'items13.g.dart';

@JsonSerializable()
class Items13 {
  const Items13({
    required this.key,
    required this.photo,
    required this.box,
    required this.name,
    required this.heading,
    required this.categoryId,
    required this.variants,
    required this.existing,
  });

  factory Items13.fromJson(Map<String, Object?> json) =>
      _$Items13FromJson(json);

  final String key;
  final int photo;
  final Box2? box;
  final String name;
  final String heading;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  final List<Variants4> variants;
  final Existing2? existing;

  Map<String, Object?> toJson() => _$Items13ToJson(this);
}
