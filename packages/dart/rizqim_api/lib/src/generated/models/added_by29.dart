// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'added_by29.g.dart';

@JsonSerializable()
class AddedBy29 {
  const AddedBy29({required this.id, required this.name});

  factory AddedBy29.fromJson(Map<String, Object?> json) =>
      _$AddedBy29FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$AddedBy29ToJson(this);
}
