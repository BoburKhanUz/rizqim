// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data411.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data411 _$Data411FromJson(Map<String, dynamic> json) => Data411(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data411ToJson(Data411 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
