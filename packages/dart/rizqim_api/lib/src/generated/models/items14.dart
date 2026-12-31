// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'box3.dart';
import 'variants5.dart';
import 'existing3.dart';

part 'items14.g.dart';

@JsonSerializable()
class Items14 {
  const Items14({
    required this.key,
    required this.photo,
    required this.box,
    required this.name,
    required this.heading,
    required this.categoryId,
    required this.variants,
    required this.existing,
  });

  factory Items14.fromJson(Map<String, Object?> json) =>
      _$Items14FromJson(json);

  final String key;
  final int photo;
  final Box3? box;
  final String name;
  final String heading;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  final List<Variants5> variants;
  final Existing3? existing;

  Map<String, Object?> toJson() => _$Items14ToJson(this);
}
