// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'store4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Store4 _$Store4FromJson(Map<String, dynamic> json) => Store4(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  timezone: json['timezone'] as String,
);

Map<String, dynamic> _$Store4ToJson(Store4 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'timezone': instance.timezone,
};
