// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data524.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data524 _$Data524FromJson(Map<String, dynamic> json) => Data524(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data524ToJson(Data524 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
