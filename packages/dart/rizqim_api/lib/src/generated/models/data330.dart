// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count4.dart';
import 'lines26.dart';

part 'data330.g.dart';

@JsonSerializable()
class Data330 {
  const Data330({required this.count, required this.lines});

  factory Data330.fromJson(Map<String, Object?> json) =>
      _$Data330FromJson(json);

  final Count4 count;
  final List<Lines26> lines;

  Map<String, Object?> toJson() => _$Data330ToJson(this);
}
