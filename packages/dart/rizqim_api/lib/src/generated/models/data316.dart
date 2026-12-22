// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'members2.dart';

part 'data316.g.dart';

@JsonSerializable()
class Data316 {
  const Data316({required this.created, required this.members});

  factory Data316.fromJson(Map<String, Object?> json) =>
      _$Data316FromJson(json);

  final int created;
  final List<Members2> members;

  Map<String, Object?> toJson() => _$Data316ToJson(this);
}
