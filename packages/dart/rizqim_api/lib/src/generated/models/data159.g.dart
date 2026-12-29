// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data159.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data159 _$Data159FromJson(Map<String, dynamic> json) => Data159(
  store: Store3.fromJson(json['store'] as Map<String, dynamic>),
  period: Period2.fromJson(json['period'] as Map<String, dynamic>),
  accounts: Accounts.fromJson(json['accounts'] as Map<String, dynamic>),
  summary: (json['summary'] as List<dynamic>)
      .map((e) => Summary4.fromJson(e as Map<String, dynamic>))
      .toList(),
  net: Net.fromJson(json['net'] as Map<String, dynamic>),
  info: Info.fromJson(json['info'] as Map<String, dynamic>),
  checks: Checks2.fromJson(json['checks'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data159ToJson(Data159 instance) => <String, dynamic>{
  'store': instance.store,
  'period': instance.period,
  'accounts': instance.accounts,
  'summary': instance.summary,
  'net': instance.net,
  'info': instance.info,
  'checks': instance.checks,
};
