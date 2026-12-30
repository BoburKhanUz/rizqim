// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data216.dart';

part 'data217.g.dart';

@JsonSerializable()
class Data217 {
  const Data217({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data217.fromJson(Map<String, Object?> json) =>
      _$Data217FromJson(json);

  final List<Data216> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data217ToJson(this);
}
