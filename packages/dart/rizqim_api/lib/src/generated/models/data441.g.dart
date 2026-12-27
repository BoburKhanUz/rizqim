// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data441.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data441 _$Data441FromJson(Map<String, dynamic> json) => Data441(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data441ToJson(Data441 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
