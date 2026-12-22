// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data399.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data399 _$Data399FromJson(Map<String, dynamic> json) => Data399(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data399ToJson(Data399 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
