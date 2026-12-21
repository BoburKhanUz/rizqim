// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data312.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data312 _$Data312FromJson(Map<String, dynamic> json) => Data312(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data312ToJson(Data312 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
