// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'posted_by7.g.dart';

@JsonSerializable()
class PostedBy7 {
  const PostedBy7({required this.id, required this.name});

  factory PostedBy7.fromJson(Map<String, Object?> json) =>
      _$PostedBy7FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$PostedBy7ToJson(this);
}
