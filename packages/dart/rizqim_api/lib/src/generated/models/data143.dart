// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data142.dart';

part 'data143.g.dart';

@JsonSerializable()
class Data143 {
  const Data143({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data143.fromJson(Map<String, Object?> json) =>
      _$Data143FromJson(json);

  final List<Data142> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data143ToJson(this);
}
