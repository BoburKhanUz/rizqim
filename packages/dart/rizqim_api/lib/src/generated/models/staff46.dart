// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'staff46.g.dart';

@JsonSerializable()
class Staff46 {
  const Staff46({required this.id, required this.name});

  factory Staff46.fromJson(Map<String, Object?> json) =>
      _$Staff46FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$Staff46ToJson(this);
}
