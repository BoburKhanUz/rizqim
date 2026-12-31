// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data549.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data549 _$Data549FromJson(Map<String, dynamic> json) => Data549(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data549ToJson(Data549 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
