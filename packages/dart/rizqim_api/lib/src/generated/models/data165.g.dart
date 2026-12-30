// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data165.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data165 _$Data165FromJson(Map<String, dynamic> json) => Data165(
  employee: User.fromJson(json['employee'] as Map<String, dynamic>),
  inviteLink: json['invite_link'] as String,
);

Map<String, dynamic> _$Data165ToJson(Data165 instance) => <String, dynamic>{
  'employee': instance.employee,
  'invite_link': instance.inviteLink,
};
