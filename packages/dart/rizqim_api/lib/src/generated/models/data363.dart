// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'schedule.dart';
import 'entry.dart';

part 'data363.g.dart';

@JsonSerializable()
class Data363 {
  const Data363({required this.schedule, required this.entry});

  factory Data363.fromJson(Map<String, Object?> json) =>
      _$Data363FromJson(json);

  final Schedule schedule;
  final Entry entry;

  Map<String, Object?> toJson() => _$Data363ToJson(this);
}
