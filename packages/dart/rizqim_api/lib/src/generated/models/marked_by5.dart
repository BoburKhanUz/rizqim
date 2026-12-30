// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'marked_by5.g.dart';

@JsonSerializable()
class MarkedBy5 {
  const MarkedBy5({required this.id, required this.name});

  factory MarkedBy5.fromJson(Map<String, Object?> json) =>
      _$MarkedBy5FromJson(json);

  final int id;
  final String name;

  Map<String, Object?> toJson() => _$MarkedBy5ToJson(this);
}
