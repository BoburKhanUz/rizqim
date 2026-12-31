// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data535.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data535 _$Data535FromJson(Map<String, dynamic> json) => Data535(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data535ToJson(Data535 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
