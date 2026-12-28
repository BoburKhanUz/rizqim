// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data503.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data503 _$Data503FromJson(Map<String, dynamic> json) => Data503(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data503ToJson(Data503 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
