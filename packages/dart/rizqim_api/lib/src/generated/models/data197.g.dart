// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data197.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data197 _$Data197FromJson(Map<String, dynamic> json) => Data197(
  campaign: Campaign.fromJson(json['campaign'] as Map<String, dynamic>),
  period: Period3.fromJson(json['period'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
  totals: Totals.fromJson(json['totals'] as Map<String, dynamic>),
  series: (json['series'] as List<dynamic>)
      .map((e) => Series.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data197ToJson(Data197 instance) => <String, dynamic>{
  'campaign': instance.campaign,
  'period': instance.period,
  'collecting': instance.collecting,
  'totals': instance.totals,
  'series': instance.series,
};
