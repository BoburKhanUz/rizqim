// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'closed_by12.g.dart';

@JsonSerializable()
class ClosedBy12 {
  const ClosedBy12({required this.id, required this.name});

  factory ClosedBy12.fromJson(Map<String, Object?> json) =>
      _$ClosedBy12FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$ClosedBy12ToJson(this);
}
