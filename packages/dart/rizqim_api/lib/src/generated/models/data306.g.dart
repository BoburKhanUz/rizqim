// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data306.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data306 _$Data306FromJson(Map<String, dynamic> json) => Data306(
  period: Period8.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  hours: (json['hours'] as List<dynamic>)
      .map((e) => Hours.fromJson(e as Map<String, dynamic>))
      .toList(),
  peak: json['peak'] == null
      ? null
      : Peak.fromJson(json['peak'] as Map<String, dynamic>),
  totals: Totals6.fromJson(json['totals'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data306ToJson(Data306 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'hours': instance.hours,
  'peak': instance.peak,
  'totals': instance.totals,
};
