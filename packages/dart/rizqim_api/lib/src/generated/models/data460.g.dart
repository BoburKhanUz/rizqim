// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data460.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data460 _$Data460FromJson(Map<String, dynamic> json) => Data460(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal35.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data460ToJson(Data460 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
