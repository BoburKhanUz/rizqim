// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data313.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data313 _$Data313FromJson(Map<String, dynamic> json) => Data313(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: UserRole.fromJson(json['role'] as String),
  branchId: (json['branch_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data313ToJson(Data313 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'branch_id': instance.branchId,
};
