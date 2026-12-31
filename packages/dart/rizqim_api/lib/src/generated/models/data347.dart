// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count4.dart';
import 'lines26.dart';

part 'data347.g.dart';

@JsonSerializable()
class Data347 {
  const Data347({required this.count, required this.lines});

  factory Data347.fromJson(Map<String, Object?> json) =>
      _$Data347FromJson(json);

  final Count4 count;
  final List<Lines26> lines;

  Map<String, Object?> toJson() => _$Data347ToJson(this);
}
