// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data323.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data323 _$Data323FromJson(Map<String, dynamic> json) => Data323(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: UserRole.fromJson(json['role'] as String),
  branchId: (json['branch_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data323ToJson(Data323 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'branch_id': instance.branchId,
};
