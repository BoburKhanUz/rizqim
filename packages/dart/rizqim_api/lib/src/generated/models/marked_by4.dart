// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'marked_by4.g.dart';

@JsonSerializable()
class MarkedBy4 {
  const MarkedBy4({required this.id, required this.name});

  factory MarkedBy4.fromJson(Map<String, Object?> json) =>
      _$MarkedBy4FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$MarkedBy4ToJson(this);
}
