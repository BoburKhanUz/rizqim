// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data450.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data450 _$Data450FromJson(Map<String, dynamic> json) => Data450(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data450ToJson(Data450 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
