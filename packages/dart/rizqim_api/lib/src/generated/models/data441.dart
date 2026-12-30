// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'members2.dart';

part 'data441.g.dart';

@JsonSerializable()
class Data441 {
  const Data441({required this.created, required this.members});

  factory Data441.fromJson(Map<String, Object?> json) =>
      _$Data441FromJson(json);

  final int created;
  final List<Members2> members;

  Map<String, Object?> toJson() => _$Data441ToJson(this);
}
