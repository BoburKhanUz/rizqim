// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'posted_by10.g.dart';

@JsonSerializable()
class PostedBy10 {
  const PostedBy10({required this.id, required this.name});

  factory PostedBy10.fromJson(Map<String, Object?> json) =>
      _$PostedBy10FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$PostedBy10ToJson(this);
}
