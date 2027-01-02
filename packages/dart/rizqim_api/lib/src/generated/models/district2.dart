// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'district2.g.dart';

@JsonSerializable()
class District2 {
  const District2({required this.id, required this.name});

  factory District2.fromJson(Map<String, Object?> json) =>
      _$District2FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$District2ToJson(this);
}
