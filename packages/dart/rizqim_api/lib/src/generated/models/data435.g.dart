// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data435.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data435 _$Data435FromJson(Map<String, dynamic> json) => Data435(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data435ToJson(Data435 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
