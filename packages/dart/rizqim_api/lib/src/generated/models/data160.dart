// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data159.dart';

part 'data160.g.dart';

@JsonSerializable()
class Data160 {
  const Data160({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data160.fromJson(Map<String, Object?> json) =>
      _$Data160FromJson(json);

  final List<Data159> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data160ToJson(this);
}
