// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data413.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data413 _$Data413FromJson(Map<String, dynamic> json) => Data413(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data413ToJson(Data413 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
