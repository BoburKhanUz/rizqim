// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data222.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data222 _$Data222FromJson(Map<String, dynamic> json) => Data222(
  campaign: Campaign.fromJson(json['campaign'] as Map<String, dynamic>),
  period: Period3.fromJson(json['period'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
  totals: Totals.fromJson(json['totals'] as Map<String, dynamic>),
  series: (json['series'] as List<dynamic>)
      .map((e) => Series.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data222ToJson(Data222 instance) => <String, dynamic>{
  'campaign': instance.campaign,
  'period': instance.period,
  'collecting': instance.collecting,
  'totals': instance.totals,
  'series': instance.series,
};
