// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data465.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data465 _$Data465FromJson(Map<String, dynamic> json) => Data465(
  serverTime: json['server_time'] as String,
  device: Device26.fromJson(json['device'] as Map<String, dynamic>),
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors2.fromJson(e as Map<String, dynamic>))
      .toList(),
  errorsCount: (json['errors_count'] as num).toInt(),
);

Map<String, dynamic> _$Data465ToJson(Data465 instance) => <String, dynamic>{
  'server_time': instance.serverTime,
  'device': instance.device,
  'errors': instance.errors,
  'errors_count': instance.errorsCount,
};
