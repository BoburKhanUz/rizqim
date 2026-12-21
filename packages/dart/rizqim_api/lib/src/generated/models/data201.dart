// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period5.dart';
import 'hours.dart';
import 'peak.dart';
import 'totals5.dart';

part 'data201.g.dart';

@JsonSerializable()
class Data201 {
  const Data201({
    required this.period,
    required this.branchId,
    required this.hours,
    required this.peak,
    required this.totals,
  });

  factory Data201.fromJson(Map<String, Object?> json) =>
      _$Data201FromJson(json);

  final Period5 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<Hours> hours;
  final Peak? peak;
  final Totals5 totals;

  Map<String, Object?> toJson() => _$Data201ToJson(this);
}
