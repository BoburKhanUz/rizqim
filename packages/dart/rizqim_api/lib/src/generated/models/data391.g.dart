// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data391.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data391 _$Data391FromJson(Map<String, dynamic> json) => Data391(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data391ToJson(Data391 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
