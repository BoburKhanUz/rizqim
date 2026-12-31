// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period10.dart';
import 'totals7.dart';
import 'refunds3.dart';
import 'rows6.dart';

part 'data308.g.dart';

@JsonSerializable()
class Data308 {
  const Data308({
    required this.period,
    required this.branchId,
    required this.groupBy,
    required this.basis,
    required this.basisLabel,
    required this.estimate,
    required this.hasRecipes,
    required this.totals,
    required this.refunds,
    required this.rows,
    required this.limits,
    required this.generatedAt,
  });

  factory Data308.fromJson(Map<String, Object?> json) =>
      _$Data308FromJson(json);

  final Period10 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  @JsonKey(name: 'group_by')
  final String groupBy;
  final String basis;
  @JsonKey(name: 'basis_label')
  final String basisLabel;
  final bool estimate;
  @JsonKey(name: 'has_recipes')
  final bool hasRecipes;
  final Totals7 totals;
  final Refunds3 refunds;
  final List<Rows6> rows;
  final List<String> limits;
  @JsonKey(name: 'generated_at')
  final String generatedAt;

  Map<String, Object?> toJson() => _$Data308ToJson(this);
}
