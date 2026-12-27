// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count7.dart';
import 'lines26.dart';
import 'after_count.dart';

part 'data285.g.dart';

@JsonSerializable()
class Data285 {
  const Data285({
    required this.count,
    required this.lines,
    required this.afterCount,
  });

  factory Data285.fromJson(Map<String, Object?> json) =>
      _$Data285FromJson(json);

  final Count7 count;
  final List<Lines26> lines;
  @JsonKey(name: 'after_count')
  final AfterCount afterCount;

  Map<String, Object?> toJson() => _$Data285ToJson(this);
}
