// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data379.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data379 _$Data379FromJson(Map<String, dynamic> json) => Data379(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data379ToJson(Data379 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
