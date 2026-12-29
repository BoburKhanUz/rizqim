// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data516.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data516 _$Data516FromJson(Map<String, dynamic> json) => Data516(
  alerts: (json['alerts'] as List<dynamic>)
      .map((e) => Alerts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  serverTime: json['server_time'] as String,
);

Map<String, dynamic> _$Data516ToJson(Data516 instance) => <String, dynamic>{
  'alerts': instance.alerts,
  'server_time': instance.serverTime,
};
