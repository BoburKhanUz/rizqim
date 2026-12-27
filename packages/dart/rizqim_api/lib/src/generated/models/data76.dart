// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data76.g.dart';

@JsonSerializable()
class Data76 {
  const Data76({required this.deleted, required this.archived});

  factory Data76.fromJson(Map<String, Object?> json) => _$Data76FromJson(json);

  final bool deleted;
  final bool archived;

  Map<String, Object?> toJson() => _$Data76ToJson(this);
}
