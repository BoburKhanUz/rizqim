// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data528.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data528 _$Data528FromJson(Map<String, dynamic> json) => Data528(
  serverTime: json['server_time'] as String,
  device: Device27.fromJson(json['device'] as Map<String, dynamic>),
  errors: (json['errors'] as List<dynamic>)
      .map((e) => Errors2.fromJson(e as Map<String, dynamic>))
      .toList(),
  errorsCount: (json['errors_count'] as num).toInt(),
);

Map<String, dynamic> _$Data528ToJson(Data528 instance) => <String, dynamic>{
  'server_time': instance.serverTime,
  'device': instance.device,
  'errors': instance.errors,
  'errors_count': instance.errorsCount,
};
