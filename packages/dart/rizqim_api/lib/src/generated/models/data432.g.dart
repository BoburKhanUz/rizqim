// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data432.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data432 _$Data432FromJson(Map<String, dynamic> json) => Data432(
  account: Account5.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry4.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal35.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data432ToJson(Data432 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
