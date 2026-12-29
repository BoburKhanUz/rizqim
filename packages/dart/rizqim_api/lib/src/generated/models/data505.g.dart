// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data505.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data505 _$Data505FromJson(Map<String, dynamic> json) => Data505(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data505ToJson(Data505 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
