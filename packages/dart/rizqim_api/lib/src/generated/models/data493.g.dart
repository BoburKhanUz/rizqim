// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data493.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data493 _$Data493FromJson(Map<String, dynamic> json) => Data493(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data493ToJson(Data493 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
