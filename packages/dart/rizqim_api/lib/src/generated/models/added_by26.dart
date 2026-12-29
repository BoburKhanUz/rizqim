// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'added_by26.g.dart';

@JsonSerializable()
class AddedBy26 {
  const AddedBy26({required this.id, required this.name});

  factory AddedBy26.fromJson(Map<String, Object?> json) =>
      _$AddedBy26FromJson(json);

  final int id;
  final String? name;

  Map<String, Object?> toJson() => _$AddedBy26ToJson(this);
}
