// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data414.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data414 _$Data414FromJson(Map<String, dynamic> json) => Data414(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data414ToJson(Data414 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
