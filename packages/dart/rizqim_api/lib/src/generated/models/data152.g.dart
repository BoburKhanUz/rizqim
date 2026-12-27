// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data152.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data152 _$Data152FromJson(Map<String, dynamic> json) => Data152(
  campaign: Campaign.fromJson(json['campaign'] as Map<String, dynamic>),
  period: Period3.fromJson(json['period'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
  totals: Totals.fromJson(json['totals'] as Map<String, dynamic>),
  series: (json['series'] as List<dynamic>)
      .map((e) => Series.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data152ToJson(Data152 instance) => <String, dynamic>{
  'campaign': instance.campaign,
  'period': instance.period,
  'collecting': instance.collecting,
  'totals': instance.totals,
  'series': instance.series,
};
