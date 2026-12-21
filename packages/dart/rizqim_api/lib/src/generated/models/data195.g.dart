// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data195.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data195 _$Data195FromJson(Map<String, dynamic> json) => Data195(
  period: Period3.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  compare: json['compare'] as String?,
  previousPeriod: json['previous_period'] == null
      ? null
      : PreviousPeriod.fromJson(
          json['previous_period'] as Map<String, dynamic>,
        ),
  branches: (json['branches'] as List<dynamic>)
      .map((e) => Branches4.fromJson(e as Map<String, dynamic>))
      .toList(),
  totals: Totals4.fromJson(json['totals'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data195ToJson(Data195 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'compare': instance.compare,
  'previous_period': instance.previousPeriod,
  'branches': instance.branches,
  'totals': instance.totals,
};
