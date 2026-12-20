// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period2.dart';
import 'hours.dart';
import 'peak.dart';
import 'totals3.dart';

part 'data191.g.dart';

@JsonSerializable()
class Data191 {
  const Data191({
    required this.period,
    required this.branchId,
    required this.hours,
    required this.peak,
    required this.totals,
  });

  factory Data191.fromJson(Map<String, Object?> json) =>
      _$Data191FromJson(json);

  final Period2 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<Hours> hours;
  final Peak? peak;
  final Totals3 totals;

  Map<String, Object?> toJson() => _$Data191ToJson(this);
}
