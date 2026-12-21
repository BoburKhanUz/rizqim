// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data143.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data143 _$Data143FromJson(Map<String, dynamic> json) => Data143(
  role: Role3.fromJson(json['role'] as String),
  permission: json['permission'] as String,
  allowed: json['allowed'] as bool,
);

Map<String, dynamic> _$Data143ToJson(Data143 instance) => <String, dynamic>{
  'role': instance.role,
  'permission': instance.permission,
  'allowed': instance.allowed,
};
