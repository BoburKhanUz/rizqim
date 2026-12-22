// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data327.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data327 _$Data327FromJson(Map<String, dynamic> json) => Data327(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data327ToJson(Data327 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
