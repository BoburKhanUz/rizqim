// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'created_by7.g.dart';

@JsonSerializable()
class CreatedBy7 {
  const CreatedBy7({required this.id, required this.name});

  factory CreatedBy7.fromJson(Map<String, Object?> json) =>
      _$CreatedBy7FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$CreatedBy7ToJson(this);
}
