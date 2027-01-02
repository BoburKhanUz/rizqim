// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data570.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data570 _$Data570FromJson(Map<String, dynamic> json) => Data570(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data570ToJson(Data570 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
