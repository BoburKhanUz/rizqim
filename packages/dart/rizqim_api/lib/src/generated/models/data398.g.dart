// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data398.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data398 _$Data398FromJson(Map<String, dynamic> json) => Data398(
  serverTime: json['server_time'] as String,
  device: Device24.fromJson(json['device'] as Map<String, dynamic>),
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors2.fromJson(e as Map<String, dynamic>))
      .toList(),
  errorsCount: (json['errors_count'] as num).toInt(),
);

Map<String, dynamic> _$Data398ToJson(Data398 instance) => <String, dynamic>{
  'server_time': instance.serverTime,
  'device': instance.device,
  'errors': instance.errors,
  'errors_count': instance.errorsCount,
};
