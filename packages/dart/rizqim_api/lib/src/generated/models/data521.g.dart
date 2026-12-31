// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data521.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data521 _$Data521FromJson(Map<String, dynamic> json) => Data521(
  serverTime: json['server_time'] as String,
  device: Device27.fromJson(json['device'] as Map<String, dynamic>),
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors2.fromJson(e as Map<String, dynamic>))
      .toList(),
  errorsCount: (json['errors_count'] as num).toInt(),
);

Map<String, dynamic> _$Data521ToJson(Data521 instance) => <String, dynamic>{
  'server_time': instance.serverTime,
  'device': instance.device,
  'errors': instance.errors,
  'errors_count': instance.errorsCount,
};
