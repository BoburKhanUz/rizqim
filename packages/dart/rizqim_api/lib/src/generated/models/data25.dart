// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'results.dart';

part 'data25.g.dart';

@JsonSerializable()
class Data25 {
  const Data25({
    required this.results,
    required this.rev,
    required this.serverTime,
  });

  factory Data25.fromJson(Map<String, Object?> json) => _$Data25FromJson(json);

  final List<Results> results;
  final String rev;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data25ToJson(this);
}
