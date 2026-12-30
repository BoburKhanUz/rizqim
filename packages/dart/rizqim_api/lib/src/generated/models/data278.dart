// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period4.dart';
import 'previous_period.dart';
import 'branches7.dart';
import 'totals5.dart';

part 'data278.g.dart';

@JsonSerializable()
class Data278 {
  const Data278({
    required this.period,
    required this.branchId,
    required this.compare,
    required this.previousPeriod,
    required this.branches,
    required this.totals,
  });

  factory Data278.fromJson(Map<String, Object?> json) =>
      _$Data278FromJson(json);

  final Period4 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final String? compare;
  @JsonKey(name: 'previous_period')
  final PreviousPeriod? previousPeriod;
  final List<Branches7> branches;
  final Totals5 totals;

  Map<String, Object?> toJson() => _$Data278ToJson(this);
}
