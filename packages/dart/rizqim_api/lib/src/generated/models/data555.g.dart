// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data555.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data555 _$Data555FromJson(Map<String, dynamic> json) => Data555(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data555ToJson(Data555 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
