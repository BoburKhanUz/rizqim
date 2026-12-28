// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data522.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data522 _$Data522FromJson(Map<String, dynamic> json) => Data522(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  role: json['role'] as String,
  staffCode: json['staff_code'] as String?,
  photoUrl: json['photo_url'] as String?,
);

Map<String, dynamic> _$Data522ToJson(Data522 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'role': instance.role,
  'staff_code': instance.staffCode,
  'photo_url': instance.photoUrl,
};
