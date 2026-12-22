// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data320.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data320 _$Data320FromJson(Map<String, dynamic> json) => Data320(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data320ToJson(Data320 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
