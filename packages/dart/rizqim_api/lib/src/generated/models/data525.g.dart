// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data525.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data525 _$Data525FromJson(Map<String, dynamic> json) => Data525(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data525ToJson(Data525 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
