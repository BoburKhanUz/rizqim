// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'members2.dart';

part 'data374.g.dart';

@JsonSerializable()
class Data374 {
  const Data374({required this.created, required this.members});

  factory Data374.fromJson(Map<String, Object?> json) =>
      _$Data374FromJson(json);

  final int created;
  final List<Members2> members;

  Map<String, Object?> toJson() => _$Data374ToJson(this);
}
