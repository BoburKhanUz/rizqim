// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'user25.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

User25 _$User25FromJson(Map<String, dynamic> json) => User25(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: json['role'] as String,
  permissions: (json['permissions'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$User25ToJson(User25 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'permissions': instance.permissions,
};
