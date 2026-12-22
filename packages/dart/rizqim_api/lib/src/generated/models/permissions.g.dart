// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'permissions.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Permissions _$PermissionsFromJson(Map<String, dynamic> json) => Permissions(
  key: json['key'] as String,
  label: json['label'] as String,
  grantable: json['grantable'] as bool,
  grantableRoles: (json['grantable_roles'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$PermissionsToJson(Permissions instance) =>
    <String, dynamic>{
      'key': instance.key,
      'label': instance.label,
      'grantable': instance.grantable,
      'grantable_roles': instance.grantableRoles,
    };
