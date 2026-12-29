// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data480.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data480 _$Data480FromJson(Map<String, dynamic> json) => Data480(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data480ToJson(Data480 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
