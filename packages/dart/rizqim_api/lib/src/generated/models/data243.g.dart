// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data243.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data243 _$Data243FromJson(Map<String, dynamic> json) => Data243(
  role: Role3.fromJson(json['role'] as String),
  permission: json['permission'] as String,
  allowed: json['allowed'] as bool,
);

Map<String, dynamic> _$Data243ToJson(Data243 instance) => <String, dynamic>{
  'role': instance.role,
  'permission': instance.permission,
  'allowed': instance.allowed,
};
