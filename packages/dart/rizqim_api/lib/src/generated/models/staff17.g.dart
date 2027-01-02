// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'staff17.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Staff17 _$Staff17FromJson(Map<String, dynamic> json) => Staff17(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: json['role'] as String,
  roleLabel: json['role_label'] as String,
  branchId: (json['branch_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Staff17ToJson(Staff17 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'role_label': instance.roleLabel,
  'branch_id': instance.branchId,
};
