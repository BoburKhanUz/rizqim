// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data518.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data518 _$Data518FromJson(Map<String, dynamic> json) => Data518(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data518ToJson(Data518 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
