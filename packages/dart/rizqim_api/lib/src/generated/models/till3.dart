// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'till3.g.dart';

@JsonSerializable()
class Till3 {
  const Till3({required this.uuid, required this.name});

  factory Till3.fromJson(Map<String, Object?> json) => _$Till3FromJson(json);

  final String uuid;
  final String? name;

  Map<String, Object?> toJson() => _$Till3ToJson(this);
}
