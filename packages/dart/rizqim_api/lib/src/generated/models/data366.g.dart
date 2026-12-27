// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data366.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data366 _$Data366FromJson(Map<String, dynamic> json) => Data366(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data366ToJson(Data366 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
