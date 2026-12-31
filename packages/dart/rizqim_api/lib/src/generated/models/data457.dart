// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'members2.dart';

part 'data457.g.dart';

@JsonSerializable()
class Data457 {
  const Data457({required this.created, required this.members});

  factory Data457.fromJson(Map<String, Object?> json) =>
      _$Data457FromJson(json);

  final int created;
  final List<Members2> members;

  Map<String, Object?> toJson() => _$Data457ToJson(this);
}
