// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'menu3.g.dart';

@JsonSerializable()
class Menu3 {
  const Menu3({
    required this.key,
    required this.name,
    this.price,
    this.categoryId,
  });

  factory Menu3.fromJson(Map<String, Object?> json) => _$Menu3FromJson(json);

  final String key;
  final String name;
  final num? price;
  @JsonKey(name: 'category_id')
  final int? categoryId;

  Map<String, Object?> toJson() => _$Menu3ToJson(this);
}
