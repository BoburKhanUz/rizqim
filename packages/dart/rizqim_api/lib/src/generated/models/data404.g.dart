// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data404.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data404 _$Data404FromJson(Map<String, dynamic> json) => Data404(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data404ToJson(Data404 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
