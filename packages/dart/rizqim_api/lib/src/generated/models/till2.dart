// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'till2.g.dart';

@JsonSerializable()
class Till2 {
  const Till2({required this.uuid, required this.name});

  factory Till2.fromJson(Map<String, Object?> json) => _$Till2FromJson(json);

  final String uuid;
  final String? name;

  Map<String, Object?> toJson() => _$Till2ToJson(this);
}
