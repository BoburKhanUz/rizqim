// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data508.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data508 _$Data508FromJson(Map<String, dynamic> json) => Data508(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data508ToJson(Data508 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
