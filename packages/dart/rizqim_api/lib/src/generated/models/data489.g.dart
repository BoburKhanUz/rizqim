// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data489.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data489 _$Data489FromJson(Map<String, dynamic> json) => Data489(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data489ToJson(Data489 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
