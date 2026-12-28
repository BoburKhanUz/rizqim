// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data479.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data479 _$Data479FromJson(Map<String, dynamic> json) => Data479(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data479ToJson(Data479 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
