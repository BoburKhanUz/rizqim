// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data318.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data318 _$Data318FromJson(Map<String, dynamic> json) => Data318(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data318ToJson(Data318 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
