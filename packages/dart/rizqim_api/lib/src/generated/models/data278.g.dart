// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data278.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data278 _$Data278FromJson(Map<String, dynamic> json) => Data278(
  period: Period4.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  compare: json['compare'] as String?,
  previousPeriod: json['previous_period'] == null
      ? null
      : PreviousPeriod.fromJson(
          json['previous_period'] as Map<String, dynamic>,
        ),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches7.fromJson(e as Map<String, dynamic>))
      .toList(),
  totals: Totals5.fromJson(json['totals'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data278ToJson(Data278 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'compare': instance.compare,
  'previous_period': instance.previousPeriod,
  'branches': instance.branches,
  'totals': instance.totals,
};
