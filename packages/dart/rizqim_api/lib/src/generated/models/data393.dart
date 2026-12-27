// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'members.dart';

part 'data393.g.dart';

@JsonSerializable()
class Data393 {
  const Data393({required this.members, required this.activeCount});

  factory Data393.fromJson(Map<String, Object?> json) =>
      _$Data393FromJson(json);

  final List<Members> members;
  @JsonKey(name: 'active_count')
  final int activeCount;

  Map<String, Object?> toJson() => _$Data393ToJson(this);
}
