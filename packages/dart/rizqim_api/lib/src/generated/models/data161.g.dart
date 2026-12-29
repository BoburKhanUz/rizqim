// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data161.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data161 _$Data161FromJson(Map<String, dynamic> json) => Data161(
  employee: User.fromJson(json['employee'] as Map<String, dynamic>),
  inviteLink: json['invite_link'] as String,
);

Map<String, dynamic> _$Data161ToJson(Data161 instance) => <String, dynamic>{
  'employee': instance.employee,
  'invite_link': instance.inviteLink,
};
