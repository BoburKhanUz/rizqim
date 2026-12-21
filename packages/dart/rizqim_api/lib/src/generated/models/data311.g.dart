// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data311.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data311 _$Data311FromJson(Map<String, dynamic> json) => Data311(
  account: Account3.fromJson(json['account'] as Map<String, dynamic>),
  entry: Entry3.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data311ToJson(Data311 instance) => <String, dynamic>{
  'account': instance.account,
  'entry': instance.entry,
};
