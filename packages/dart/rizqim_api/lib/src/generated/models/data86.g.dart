// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data86.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data86 _$Data86FromJson(Map<String, dynamic> json) => Data86(
  employee: User.fromJson(json['employee'] as Map<String, dynamic>),
  inviteLink: json['invite_link'] as String,
);

Map<String, dynamic> _$Data86ToJson(Data86 instance) => <String, dynamic>{
  'employee': instance.employee,
  'invite_link': instance.inviteLink,
};
