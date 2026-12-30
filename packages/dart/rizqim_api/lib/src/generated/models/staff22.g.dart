// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'staff22.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Staff22 _$Staff22FromJson(Map<String, dynamic> json) => Staff22(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: json['role'] as String,
  photoUrl: json['photo_url'] as String?,
);

Map<String, dynamic> _$Staff22ToJson(Staff22 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'photo_url': instance.photoUrl,
};
