// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'results2.dart';

part 'data87.g.dart';

@JsonSerializable()
class Data87 {
  const Data87({
    required this.results,
    required this.rev,
    required this.serverTime,
  });

  factory Data87.fromJson(Map<String, Object?> json) => _$Data87FromJson(json);

  final List<Results2> results;
  final String rev;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data87ToJson(this);
}
