// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'box4.dart';
import 'variants6.dart';
import 'existing4.dart';

part 'items15.g.dart';

@JsonSerializable()
class Items15 {
  const Items15({
    required this.key,
    required this.photo,
    required this.box,
    required this.name,
    required this.heading,
    required this.categoryId,
    required this.variants,
    required this.existing,
  });

  factory Items15.fromJson(Map<String, Object?> json) =>
      _$Items15FromJson(json);

  final String key;
  final int photo;
  final Box4? box;
  final String name;
  final String heading;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  final List<Variants6> variants;
  final Existing4? existing;

  Map<String, Object?> toJson() => _$Items15ToJson(this);
}
