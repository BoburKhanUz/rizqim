// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data71.g.dart';

@JsonSerializable()
class Data71 {
  const Data71({required this.deleted, required this.archived});

  factory Data71.fromJson(Map<String, Object?> json) => _$Data71FromJson(json);

  final bool deleted;
  final bool archived;

  Map<String, Object?> toJson() => _$Data71ToJson(this);
}
