// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data425.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data425 _$Data425FromJson(Map<String, dynamic> json) => Data425(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data425ToJson(Data425 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
