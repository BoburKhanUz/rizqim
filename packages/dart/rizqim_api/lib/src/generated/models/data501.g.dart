// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data501.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data501 _$Data501FromJson(Map<String, dynamic> json) => Data501(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data501ToJson(Data501 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
