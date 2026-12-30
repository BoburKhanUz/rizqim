// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data434.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data434 _$Data434FromJson(Map<String, dynamic> json) => Data434(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data434ToJson(Data434 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
