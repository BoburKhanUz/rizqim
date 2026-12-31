// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count7.dart';
import 'lines28.dart';
import 'after_count.dart';

part 'data344.g.dart';

@JsonSerializable()
class Data344 {
  const Data344({
    required this.count,
    required this.lines,
    required this.afterCount,
  });

  factory Data344.fromJson(Map<String, Object?> json) =>
      _$Data344FromJson(json);

  final Count7 count;
  final List<Lines28> lines;
  @JsonKey(name: 'after_count')
  final AfterCount afterCount;

  Map<String, Object?> toJson() => _$Data344ToJson(this);
}
