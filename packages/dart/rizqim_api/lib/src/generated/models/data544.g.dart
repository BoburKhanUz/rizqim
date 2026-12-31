// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data544.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data544 _$Data544FromJson(Map<String, dynamic> json) => Data544(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data544ToJson(Data544 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
