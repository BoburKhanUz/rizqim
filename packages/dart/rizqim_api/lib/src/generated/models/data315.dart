// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'count4.dart';
import 'lines24.dart';

part 'data315.g.dart';

@JsonSerializable()
class Data315 {
  const Data315({required this.count, required this.lines});

  factory Data315.fromJson(Map<String, Object?> json) =>
      _$Data315FromJson(json);

  final Count4 count;
  final List<Lines24> lines;

  Map<String, Object?> toJson() => _$Data315ToJson(this);
}
