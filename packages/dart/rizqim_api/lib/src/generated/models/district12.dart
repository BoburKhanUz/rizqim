// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'district12.g.dart';

@JsonSerializable()
class District12 {
  const District12({required this.id, required this.name});

  factory District12.fromJson(Map<String, Object?> json) =>
      _$District12FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$District12ToJson(this);
}
