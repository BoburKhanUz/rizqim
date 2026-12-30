// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data521.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data521 _$Data521FromJson(Map<String, dynamic> json) => Data521(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data521ToJson(Data521 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
