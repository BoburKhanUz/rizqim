// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'unit.dart';

part 'variants7.g.dart';

@JsonSerializable()
class Variants7 {
  const Variants7({required this.unit, required this.price, this.name});

  factory Variants7.fromJson(Map<String, Object?> json) =>
      _$Variants7FromJson(json);

  final String? name;
  final Unit unit;
  final num price;

  Map<String, Object?> toJson() => _$Variants7ToJson(this);
}
