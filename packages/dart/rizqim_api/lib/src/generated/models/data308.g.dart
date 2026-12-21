// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data308.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data308 _$Data308FromJson(Map<String, dynamic> json) => Data308(
  account: Account.fromJson(json['account'] as String),
  member: Member.fromJson(json['member'] as Map<String, dynamic>),
  usage: Usage.fromJson(json['usage'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data308ToJson(Data308 instance) => <String, dynamic>{
  'account': instance.account,
  'member': instance.member,
  'usage': instance.usage,
};
