// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'hall35.g.dart';

@JsonSerializable()
class Hall35 {
  const Hall35({required this.id, required this.name});

  factory Hall35.fromJson(Map<String, Object?> json) => _$Hall35FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$Hall35ToJson(this);
}
