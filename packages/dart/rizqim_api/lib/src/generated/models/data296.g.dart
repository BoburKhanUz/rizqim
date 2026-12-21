// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data296.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data296 _$Data296FromJson(Map<String, dynamic> json) => Data296(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data296ToJson(Data296 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
