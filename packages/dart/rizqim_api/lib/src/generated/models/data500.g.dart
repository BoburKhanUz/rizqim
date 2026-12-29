// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data500.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data500 _$Data500FromJson(Map<String, dynamic> json) => Data500(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data500ToJson(Data500 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
