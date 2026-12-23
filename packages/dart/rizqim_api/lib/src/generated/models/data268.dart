// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count7.dart';
import 'lines26.dart';
import 'after_count.dart';

part 'data268.g.dart';

@JsonSerializable()
class Data268 {
  const Data268({
    required this.count,
    required this.lines,
    required this.afterCount,
  });

  factory Data268.fromJson(Map<String, Object?> json) =>
      _$Data268FromJson(json);

  final Count7 count;
  final List<Lines26> lines;
  @JsonKey(name: 'after_count')
  final AfterCount afterCount;

  Map<String, Object?> toJson() => _$Data268ToJson(this);
}
