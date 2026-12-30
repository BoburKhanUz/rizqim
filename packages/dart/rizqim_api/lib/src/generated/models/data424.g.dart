// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data424.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data424 _$Data424FromJson(Map<String, dynamic> json) => Data424(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data424ToJson(Data424 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
