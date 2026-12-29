// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data504.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data504 _$Data504FromJson(Map<String, dynamic> json) => Data504(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data504ToJson(Data504 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
