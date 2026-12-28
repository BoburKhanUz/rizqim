// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data466.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data466 _$Data466FromJson(Map<String, dynamic> json) => Data466(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data466ToJson(Data466 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
