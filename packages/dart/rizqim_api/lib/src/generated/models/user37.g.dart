// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'user37.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

User37 _$User37FromJson(Map<String, dynamic> json) => User37(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: UserRole.fromJson(json['role'] as String),
  branchId: (json['branch_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$User37ToJson(User37 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'branch_id': instance.branchId,
};
