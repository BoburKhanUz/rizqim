// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'members2.dart';

part 'data362.g.dart';

@JsonSerializable()
class Data362 {
  const Data362({required this.created, required this.members});

  factory Data362.fromJson(Map<String, Object?> json) =>
      _$Data362FromJson(json);

  final int created;
  final List<Members2> members;

  Map<String, Object?> toJson() => _$Data362ToJson(this);
}
