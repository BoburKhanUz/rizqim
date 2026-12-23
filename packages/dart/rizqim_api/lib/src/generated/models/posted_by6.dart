// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'posted_by6.g.dart';

@JsonSerializable()
class PostedBy6 {
  const PostedBy6({required this.id, required this.name});

  factory PostedBy6.fromJson(Map<String, Object?> json) =>
      _$PostedBy6FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$PostedBy6ToJson(this);
}
