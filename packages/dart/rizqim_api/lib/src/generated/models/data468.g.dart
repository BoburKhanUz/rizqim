// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data468.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data468 _$Data468FromJson(Map<String, dynamic> json) => Data468(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data468ToJson(Data468 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
