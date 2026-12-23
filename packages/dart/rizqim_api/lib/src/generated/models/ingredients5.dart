// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'ingredients5.g.dart';

@JsonSerializable()
class Ingredients5 {
  const Ingredients5({
    required this.id,
    required this.name,
    required this.baseUnit,
  });

  factory Ingredients5.fromJson(Map<String, Object?> json) =>
      _$Ingredients5FromJson(json);

  final int id;
  final String name;
  @JsonKey(name: 'base_unit')
  final String baseUnit;

  Map<String, Object?> toJson() => _$Ingredients5ToJson(this);
}
