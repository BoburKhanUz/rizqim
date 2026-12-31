// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'box6.dart';
import 'variants9.dart';
import 'existing6.dart';

part 'items18.g.dart';

@JsonSerializable()
class Items18 {
  const Items18({
    required this.key,
    required this.photo,
    required this.box,
    required this.name,
    required this.heading,
    required this.categoryId,
    required this.variants,
    required this.existing,
  });

  factory Items18.fromJson(Map<String, Object?> json) =>
      _$Items18FromJson(json);

  final String key;
  final int photo;
  final Box6? box;
  final String name;
  final String heading;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  final List<Variants9> variants;
  final Existing6? existing;

  Map<String, Object?> toJson() => _$Items18ToJson(this);
}
