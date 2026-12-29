// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'weighed_by30.g.dart';

@JsonSerializable()
class WeighedBy30 {
  const WeighedBy30({required this.id, required this.name});

  factory WeighedBy30.fromJson(Map<String, Object?> json) =>
      _$WeighedBy30FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$WeighedBy30ToJson(this);
}
