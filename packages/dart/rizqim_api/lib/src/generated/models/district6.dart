// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'district6.g.dart';

@JsonSerializable()
class District6 {
  const District6({required this.id, required this.name});

  factory District6.fromJson(Map<String, Object?> json) =>
      _$District6FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$District6ToJson(this);
}
