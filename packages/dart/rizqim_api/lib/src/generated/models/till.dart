// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'till.g.dart';

@JsonSerializable()
class Till {
  const Till({required this.uuid, required this.name});

  factory Till.fromJson(Map<String, Object?> json) => _$TillFromJson(json);

  final String uuid;
  final String? name;

  Map<String, Object?> toJson() => _$TillToJson(this);
}
