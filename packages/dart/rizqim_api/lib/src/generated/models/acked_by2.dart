// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'acked_by2.g.dart';

@JsonSerializable()
class AckedBy2 {
  const AckedBy2({required this.id, required this.name});

  factory AckedBy2.fromJson(Map<String, Object?> json) =>
      _$AckedBy2FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$AckedBy2ToJson(this);
}
