// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'posted_by.g.dart';

@JsonSerializable()
class PostedBy {
  const PostedBy({required this.id, required this.name});

  factory PostedBy.fromJson(Map<String, Object?> json) =>
      _$PostedByFromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$PostedByToJson(this);
}
