// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data381.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data381 _$Data381FromJson(Map<String, dynamic> json) => Data381(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  serviceState: json['service_state'] as String?,
  serviceStateAt: json['service_state_at'] as String?,
);

Map<String, dynamic> _$Data381ToJson(Data381 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'service_state': instance.serviceState,
  'service_state_at': instance.serviceStateAt,
};
