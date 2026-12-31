// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'box5.dart';
import 'variants8.dart';
import 'existing5.dart';

part 'items17.g.dart';

@JsonSerializable()
class Items17 {
  const Items17({
    required this.key,
    required this.photo,
    required this.box,
    required this.name,
    required this.heading,
    required this.categoryId,
    required this.variants,
    required this.existing,
  });

  factory Items17.fromJson(Map<String, Object?> json) =>
      _$Items17FromJson(json);

  final String key;
  final int photo;
  final Box5? box;
  final String name;
  final String heading;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  final List<Variants8> variants;
  final Existing5? existing;

  Map<String, Object?> toJson() => _$Items17ToJson(this);
}
