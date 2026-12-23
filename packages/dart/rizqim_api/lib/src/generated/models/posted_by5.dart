// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'posted_by5.g.dart';

@JsonSerializable()
class PostedBy5 {
  const PostedBy5({required this.id, required this.name});

  factory PostedBy5.fromJson(Map<String, Object?> json) =>
      _$PostedBy5FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$PostedBy5ToJson(this);
}
