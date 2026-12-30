// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data545.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data545 _$Data545FromJson(Map<String, dynamic> json) => Data545(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: json['role'] as String,
  staffCode: json['staff_code'] as String?,
  photoUrl: json['photo_url'] as String?,
);

Map<String, dynamic> _$Data545ToJson(Data545 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'staff_code': instance.staffCode,
  'photo_url': instance.photoUrl,
};
