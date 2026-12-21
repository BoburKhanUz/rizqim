// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data136.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data136 _$Data136FromJson(Map<String, dynamic> json) => Data136(
  role: Role3.fromJson(json['role'] as String),
  permission: json['permission'] as String,
  allowed: json['allowed'] as bool,
);

Map<String, dynamic> _$Data136ToJson(Data136 instance) => <String, dynamic>{
  'role': instance.role,
  'permission': instance.permission,
  'allowed': instance.allowed,
};
