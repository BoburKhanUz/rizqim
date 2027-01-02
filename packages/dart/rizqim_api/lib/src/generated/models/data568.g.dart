// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data568.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data568 _$Data568FromJson(Map<String, dynamic> json) => Data568(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data568ToJson(Data568 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
