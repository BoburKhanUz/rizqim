// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data192.dart';

part 'data193.g.dart';

@JsonSerializable()
class Data193 {
  const Data193({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data193.fromJson(Map<String, Object?> json) =>
      _$Data193FromJson(json);

  final List<Data192> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data193ToJson(this);
}
