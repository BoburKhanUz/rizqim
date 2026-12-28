// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data309.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data309 _$Data309FromJson(Map<String, dynamic> json) => Data309(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: UserRole.fromJson(json['role'] as String),
  branchId: (json['branch_id'] as num?)?.toInt(),
);

Map<String, dynamic> _$Data309ToJson(Data309 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'branch_id': instance.branchId,
};
