// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'posted_by2.g.dart';

@JsonSerializable()
class PostedBy2 {
  const PostedBy2({required this.id, required this.name});

  factory PostedBy2.fromJson(Map<String, Object?> json) =>
      _$PostedBy2FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$PostedBy2ToJson(this);
}
