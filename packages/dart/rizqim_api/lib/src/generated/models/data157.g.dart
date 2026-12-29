// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data157.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data157 _$Data157FromJson(Map<String, dynamic> json) => Data157(
  employee: User.fromJson(json['employee'] as Map<String, dynamic>),
  inviteLink: json['invite_link'] as String,
);

Map<String, dynamic> _$Data157ToJson(Data157 instance) => <String, dynamic>{
  'employee': instance.employee,
  'invite_link': instance.inviteLink,
};
