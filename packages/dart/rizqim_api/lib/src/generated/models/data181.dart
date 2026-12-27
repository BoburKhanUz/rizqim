// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data180.dart';

part 'data181.g.dart';

@JsonSerializable()
class Data181 {
  const Data181({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data181.fromJson(Map<String, Object?> json) =>
      _$Data181FromJson(json);

  final List<Data180> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data181ToJson(this);
}
