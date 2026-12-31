// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data542.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data542 _$Data542FromJson(Map<String, dynamic> json) => Data542(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data542ToJson(Data542 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
