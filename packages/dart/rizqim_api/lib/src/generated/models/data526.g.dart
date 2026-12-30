// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data526.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data526 _$Data526FromJson(Map<String, dynamic> json) => Data526(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data526ToJson(Data526 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
