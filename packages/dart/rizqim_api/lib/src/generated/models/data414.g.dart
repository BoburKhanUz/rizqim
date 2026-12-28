// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data414.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data414 _$Data414FromJson(Map<String, dynamic> json) => Data414(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data414ToJson(Data414 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
