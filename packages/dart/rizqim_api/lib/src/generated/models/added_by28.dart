// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'added_by28.g.dart';

@JsonSerializable()
class AddedBy28 {
  const AddedBy28({required this.id, required this.name});

  factory AddedBy28.fromJson(Map<String, Object?> json) =>
      _$AddedBy28FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$AddedBy28ToJson(this);
}
