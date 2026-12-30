// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data512.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data512 _$Data512FromJson(Map<String, dynamic> json) => Data512(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data512ToJson(Data512 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
