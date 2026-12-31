// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data536.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data536 _$Data536FromJson(Map<String, dynamic> json) => Data536(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data536ToJson(Data536 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
