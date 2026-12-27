// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'user35.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

User35 _$User35FromJson(Map<String, dynamic> json) => User35(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: UserRole.fromJson(json['role'] as String),
  branchId: (json['branch_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$User35ToJson(User35 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'branch_id': instance.branchId,
};
