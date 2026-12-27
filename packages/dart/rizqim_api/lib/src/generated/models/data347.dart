// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'schedule2.dart';
import 'entry2.dart';
import 'fiscal22.dart';

part 'data347.g.dart';

@JsonSerializable()
class Data347 {
  const Data347({
    required this.schedule,
    required this.entry,
    required this.fiscal,
  });

  factory Data347.fromJson(Map<String, Object?> json) =>
      _$Data347FromJson(json);

  final Schedule2 schedule;
  final Entry2 entry;
  final Fiscal22 fiscal;

  Map<String, Object?> toJson() => _$Data347ToJson(this);
}
