// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data536.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data536 _$Data536FromJson(Map<String, dynamic> json) => Data536(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data536ToJson(Data536 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
