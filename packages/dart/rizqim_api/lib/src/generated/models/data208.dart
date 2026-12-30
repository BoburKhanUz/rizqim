// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data207.dart';

part 'data208.g.dart';

@JsonSerializable()
class Data208 {
  const Data208({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data208.fromJson(Map<String, Object?> json) =>
      _$Data208FromJson(json);

  final List<Data207> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data208ToJson(this);
}
