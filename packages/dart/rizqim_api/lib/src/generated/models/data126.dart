// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data125.dart';

part 'data126.g.dart';

@JsonSerializable()
class Data126 {
  const Data126({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data126.fromJson(Map<String, Object?> json) =>
      _$Data126FromJson(json);

  final List<Data125> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data126ToJson(this);
}
