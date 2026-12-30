// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data521.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data521 _$Data521FromJson(Map<String, dynamic> json) => Data521(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data521ToJson(Data521 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
