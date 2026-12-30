// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'marked_by.g.dart';

@JsonSerializable()
class MarkedBy {
  const MarkedBy({required this.id, required this.name});

  factory MarkedBy.fromJson(Map<String, Object?> json) =>
      _$MarkedByFromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$MarkedByToJson(this);
}
