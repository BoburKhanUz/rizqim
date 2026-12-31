// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data289.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data289 _$Data289FromJson(Map<String, dynamic> json) => Data289(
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

Map<String, dynamic> _$Data289ToJson(Data289 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'compare': instance.compare,
  'previous_period': instance.previousPeriod,
  'branches': instance.branches,
  'totals': instance.totals,
};
