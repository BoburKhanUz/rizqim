// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'district8.g.dart';

@JsonSerializable()
class District8 {
  const District8({required this.id, required this.name});

  factory District8.fromJson(Map<String, Object?> json) =>
      _$District8FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$District8ToJson(this);
}
