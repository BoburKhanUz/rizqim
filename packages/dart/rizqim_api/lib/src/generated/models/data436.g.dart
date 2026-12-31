// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data436.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data436 _$Data436FromJson(Map<String, dynamic> json) => Data436(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data436ToJson(Data436 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
