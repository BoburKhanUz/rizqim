// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data503.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data503 _$Data503FromJson(Map<String, dynamic> json) => Data503(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data503ToJson(Data503 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
