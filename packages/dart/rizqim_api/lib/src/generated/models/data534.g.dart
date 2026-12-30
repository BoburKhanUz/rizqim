// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data534.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data534 _$Data534FromJson(Map<String, dynamic> json) => Data534(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data534ToJson(Data534 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
