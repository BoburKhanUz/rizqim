// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'acked_by.g.dart';

@JsonSerializable()
class AckedBy {
  const AckedBy({required this.id, required this.name});

  factory AckedBy.fromJson(Map<String, Object?> json) =>
      _$AckedByFromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$AckedByToJson(this);
}
