// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data291.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data291 _$Data291FromJson(Map<String, dynamic> json) => Data291(
  period: Period10.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  groupBy: json['group_by'] as String,
  basis: json['basis'] as String,
  basisLabel: json['basis_label'] as String,
  estimate: json['estimate'] as bool,
  hasRecipes: json['has_recipes'] as bool,
  totals: Totals7.fromJson(json['totals'] as Map<String, dynamic>),
  refunds: Refunds3.fromJson(json['refunds'] as Map<String, dynamic>),
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows6.fromJson(e as Map<String, dynamic>))
      .toList(),
  limits: (json['limits'] as List<dynamic>).map((e) => e as String).toList(),
  generatedAt: json['generated_at'] as String,
);

Map<String, dynamic> _$Data291ToJson(Data291 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'group_by': instance.groupBy,
  'basis': instance.basis,
  'basis_label': instance.basisLabel,
  'estimate': instance.estimate,
  'has_recipes': instance.hasRecipes,
  'totals': instance.totals,
  'refunds': instance.refunds,
  'rows': instance.rows,
  'limits': instance.limits,
  'generated_at': instance.generatedAt,
};
