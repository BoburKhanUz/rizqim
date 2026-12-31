// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data523.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data523 _$Data523FromJson(Map<String, dynamic> json) => Data523(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data523ToJson(Data523 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
