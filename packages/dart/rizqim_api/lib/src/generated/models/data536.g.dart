// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data536.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data536 _$Data536FromJson(Map<String, dynamic> json) => Data536(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data536ToJson(Data536 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
