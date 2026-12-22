// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period8.dart';
import 'hours.dart';
import 'peak.dart';
import 'totals6.dart';

part 'data223.g.dart';

@JsonSerializable()
class Data223 {
  const Data223({
    required this.period,
    required this.branchId,
    required this.hours,
    required this.peak,
    required this.totals,
  });

  factory Data223.fromJson(Map<String, Object?> json) =>
      _$Data223FromJson(json);

  final Period8 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<Hours> hours;
  final Peak? peak;
  final Totals6 totals;

  Map<String, Object?> toJson() => _$Data223ToJson(this);
}
