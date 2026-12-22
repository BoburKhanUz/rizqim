// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data206.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data206 _$Data206FromJson(Map<String, dynamic> json) => Data206(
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

Map<String, dynamic> _$Data206ToJson(Data206 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'hours': instance.hours,
  'peak': instance.peak,
  'totals': instance.totals,
};
