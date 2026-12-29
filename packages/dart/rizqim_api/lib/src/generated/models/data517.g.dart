// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data517.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data517 _$Data517FromJson(Map<String, dynamic> json) => Data517(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data517ToJson(Data517 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
