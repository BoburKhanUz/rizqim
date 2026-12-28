// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data492.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data492 _$Data492FromJson(Map<String, dynamic> json) => Data492(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data492ToJson(Data492 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
