// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data537.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data537 _$Data537FromJson(Map<String, dynamic> json) => Data537(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: json['role'] as String,
  staffCode: json['staff_code'] as String?,
  photoUrl: json['photo_url'] as String?,
);

Map<String, dynamic> _$Data537ToJson(Data537 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'staff_code': instance.staffCode,
  'photo_url': instance.photoUrl,
};
