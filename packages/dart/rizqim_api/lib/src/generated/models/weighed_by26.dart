// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'weighed_by26.g.dart';

@JsonSerializable()
class WeighedBy26 {
  const WeighedBy26({required this.id, required this.name});

  factory WeighedBy26.fromJson(Map<String, Object?> json) =>
      _$WeighedBy26FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$WeighedBy26ToJson(this);
}
