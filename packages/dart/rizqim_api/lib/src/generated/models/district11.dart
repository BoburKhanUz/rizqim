// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'district11.g.dart';

@JsonSerializable()
class District11 {
  const District11({required this.id, required this.name});

  factory District11.fromJson(Map<String, Object?> json) =>
      _$District11FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$District11ToJson(this);
}
