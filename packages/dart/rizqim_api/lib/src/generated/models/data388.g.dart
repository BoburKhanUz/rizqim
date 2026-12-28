// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data388.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data388 _$Data388FromJson(Map<String, dynamic> json) => Data388(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data388ToJson(Data388 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
