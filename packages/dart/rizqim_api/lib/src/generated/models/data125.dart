// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data124.dart';

part 'data125.g.dart';

@JsonSerializable()
class Data125 {
  const Data125({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data125.fromJson(Map<String, Object?> json) =>
      _$Data125FromJson(json);

  final List<Data124> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data125ToJson(this);
}
