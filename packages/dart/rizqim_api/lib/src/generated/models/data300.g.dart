// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data300.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data300 _$Data300FromJson(Map<String, dynamic> json) => Data300(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data300ToJson(Data300 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
