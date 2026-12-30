// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data527.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data527 _$Data527FromJson(Map<String, dynamic> json) => Data527(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data527ToJson(Data527 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
