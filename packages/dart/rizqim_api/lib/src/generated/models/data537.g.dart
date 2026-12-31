// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data537.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data537 _$Data537FromJson(Map<String, dynamic> json) => Data537(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data537ToJson(Data537 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
