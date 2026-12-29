// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data415.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data415 _$Data415FromJson(Map<String, dynamic> json) => Data415(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data415ToJson(Data415 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
