// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'store5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Store5 _$Store5FromJson(Map<String, dynamic> json) => Store5(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  timezone: json['timezone'] as String,
);

Map<String, dynamic> _$Store5ToJson(Store5 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'timezone': instance.timezone,
};
