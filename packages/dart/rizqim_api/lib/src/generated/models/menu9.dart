// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'menu9.g.dart';

@JsonSerializable()
class Menu9 {
  const Menu9({
    required this.key,
    required this.name,
    required this.price,
    required this.categoryId,
  });

  factory Menu9.fromJson(Map<String, Object?> json) => _$Menu9FromJson(json);

  final String key;
  final String name;
  final String? price;
  @JsonKey(name: 'category_id')
  final int? categoryId;

  Map<String, Object?> toJson() => _$Menu9ToJson(this);
}
