// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period2.dart';
import 'previous_period.dart';
import 'branches4.dart';
import 'totals3.dart';

part 'data188.g.dart';

@JsonSerializable()
class Data188 {
  const Data188({
    required this.period,
    required this.branchId,
    required this.compare,
    required this.previousPeriod,
    required this.branches,
    required this.totals,
  });

  factory Data188.fromJson(Map<String, Object?> json) =>
      _$Data188FromJson(json);

  final Period2 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final String? compare;
  @JsonKey(name: 'previous_period')
  final PreviousPeriod? previousPeriod;
  final List<Branches4> branches;
  final Totals3 totals;

  Map<String, Object?> toJson() => _$Data188ToJson(this);
}
