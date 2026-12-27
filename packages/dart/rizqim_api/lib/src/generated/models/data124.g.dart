// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data124.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data124 _$Data124FromJson(Map<String, dynamic> json) => Data124(
  store: Store2.fromJson(json['store'] as Map<String, dynamic>),
  period: Period2.fromJson(json['period'] as Map<String, dynamic>),
  accounts: Accounts.fromJson(json['accounts'] as Map<String, dynamic>),
  summary: (json['summary'] as List<dynamic>)
      .map((e) => Summary4.fromJson(e as Map<String, dynamic>))
      .toList(),
  net: Net.fromJson(json['net'] as Map<String, dynamic>),
  info: Info.fromJson(json['info'] as Map<String, dynamic>),
  checks: Checks2.fromJson(json['checks'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data124ToJson(Data124 instance) => <String, dynamic>{
  'store': instance.store,
  'period': instance.period,
  'accounts': instance.accounts,
  'summary': instance.summary,
  'net': instance.net,
  'info': instance.info,
  'checks': instance.checks,
};
