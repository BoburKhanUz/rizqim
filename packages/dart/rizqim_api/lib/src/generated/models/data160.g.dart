// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data160.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data160 _$Data160FromJson(Map<String, dynamic> json) => Data160(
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

Map<String, dynamic> _$Data160ToJson(Data160 instance) => <String, dynamic>{
  'store': instance.store,
  'period': instance.period,
  'accounts': instance.accounts,
  'summary': instance.summary,
  'net': instance.net,
  'info': instance.info,
  'checks': instance.checks,
};
