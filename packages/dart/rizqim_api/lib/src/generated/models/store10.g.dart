// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'store10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Store10 _$Store10FromJson(Map<String, dynamic> json) => Store10(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  timezone: json['timezone'] as String,
);

Map<String, dynamic> _$Store10ToJson(Store10 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'timezone': instance.timezone,
};
