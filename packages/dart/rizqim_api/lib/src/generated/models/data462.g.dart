// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data462.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data462 _$Data462FromJson(Map<String, dynamic> json) => Data462(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data462ToJson(Data462 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
