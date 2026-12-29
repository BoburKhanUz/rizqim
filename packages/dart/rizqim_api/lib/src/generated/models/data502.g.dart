// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data502.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data502 _$Data502FromJson(Map<String, dynamic> json) => Data502(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data502ToJson(Data502 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
