// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data156.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data156 _$Data156FromJson(Map<String, dynamic> json) => Data156(
  employee: User.fromJson(json['employee'] as Map<String, dynamic>),
  inviteLink: json['invite_link'] as String,
);

Map<String, dynamic> _$Data156ToJson(Data156 instance) => <String, dynamic>{
  'employee': instance.employee,
  'invite_link': instance.inviteLink,
};
