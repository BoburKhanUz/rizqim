// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data367.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data367 _$Data367FromJson(Map<String, dynamic> json) => Data367(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data367ToJson(Data367 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
