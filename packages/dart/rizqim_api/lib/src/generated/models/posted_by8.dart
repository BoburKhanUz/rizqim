// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'posted_by8.g.dart';

@JsonSerializable()
class PostedBy8 {
  const PostedBy8({required this.id, required this.name});

  factory PostedBy8.fromJson(Map<String, Object?> json) =>
      _$PostedBy8FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$PostedBy8ToJson(this);
}
