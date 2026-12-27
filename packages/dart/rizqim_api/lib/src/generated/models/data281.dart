// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count4.dart';
import 'lines24.dart';

part 'data281.g.dart';

@JsonSerializable()
class Data281 {
  const Data281({required this.count, required this.lines});

  factory Data281.fromJson(Map<String, Object?> json) =>
      _$Data281FromJson(json);

  final Count4 count;
  final List<Lines24> lines;

  Map<String, Object?> toJson() => _$Data281ToJson(this);
}
