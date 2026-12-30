// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data445.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data445 _$Data445FromJson(Map<String, dynamic> json) => Data445(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal35.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data445ToJson(Data445 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
