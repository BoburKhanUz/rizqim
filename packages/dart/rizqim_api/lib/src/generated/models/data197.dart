// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period4.dart';
import 'previous_period.dart';
import 'branches4.dart';
import 'totals5.dart';

part 'data197.g.dart';

@JsonSerializable()
class Data197 {
  const Data197({
    required this.period,
    required this.branchId,
    required this.compare,
    required this.previousPeriod,
    required this.branches,
    required this.totals,
  });

  factory Data197.fromJson(Map<String, Object?> json) =>
      _$Data197FromJson(json);

  final Period4 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final String? compare;
  @JsonKey(name: 'previous_period')
  final PreviousPeriod? previousPeriod;
  final List<Branches4> branches;
  final Totals5 totals;

  Map<String, Object?> toJson() => _$Data197ToJson(this);
}
