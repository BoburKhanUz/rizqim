// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data529.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data529 _$Data529FromJson(Map<String, dynamic> json) => Data529(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data529ToJson(Data529 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
