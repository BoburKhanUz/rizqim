// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'members.dart';

part 'data360.g.dart';

@JsonSerializable()
class Data360 {
  const Data360({required this.members, required this.activeCount});

  factory Data360.fromJson(Map<String, Object?> json) =>
      _$Data360FromJson(json);

  final List<Members> members;
  @JsonKey(name: 'active_count')
  final int activeCount;

  Map<String, Object?> toJson() => _$Data360ToJson(this);
}
