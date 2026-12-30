// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'store8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Store8 _$Store8FromJson(Map<String, dynamic> json) => Store8(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  timezone: json['timezone'] as String,
);

Map<String, dynamic> _$Store8ToJson(Store8 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'timezone': instance.timezone,
};
