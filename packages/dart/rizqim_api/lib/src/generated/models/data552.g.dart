// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data552.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data552 _$Data552FromJson(Map<String, dynamic> json) => Data552(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data552ToJson(Data552 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
