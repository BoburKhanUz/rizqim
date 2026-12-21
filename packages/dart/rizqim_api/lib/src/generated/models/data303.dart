// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'members2.dart';

part 'data303.g.dart';

@JsonSerializable()
class Data303 {
  const Data303({required this.created, required this.members});

  factory Data303.fromJson(Map<String, Object?> json) =>
      _$Data303FromJson(json);

  final int created;
  final List<Members2> members;

  Map<String, Object?> toJson() => _$Data303ToJson(this);
}
