// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'menu8.g.dart';

@JsonSerializable()
class Menu8 {
  const Menu8({
    required this.key,
    required this.name,
    required this.price,
    required this.categoryId,
  });

  factory Menu8.fromJson(Map<String, Object?> json) => _$Menu8FromJson(json);

  final String key;
  final String name;
  final String? price;
  @JsonKey(name: 'category_id')
  final int? categoryId;

  Map<String, Object?> toJson() => _$Menu8ToJson(this);
}
