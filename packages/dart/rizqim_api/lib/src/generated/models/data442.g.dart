// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data442.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data442 _$Data442FromJson(Map<String, dynamic> json) => Data442(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data442ToJson(Data442 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
