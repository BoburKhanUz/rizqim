// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data514.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data514 _$Data514FromJson(Map<String, dynamic> json) => Data514(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data514ToJson(Data514 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
