// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data511.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data511 _$Data511FromJson(Map<String, dynamic> json) => Data511(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data511ToJson(Data511 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
