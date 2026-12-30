// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data203.dart';

part 'data204.g.dart';

@JsonSerializable()
class Data204 {
  const Data204({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data204.fromJson(Map<String, Object?> json) =>
      _$Data204FromJson(json);

  final List<Data203> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data204ToJson(this);
}
