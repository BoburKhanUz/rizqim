// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data538.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data538 _$Data538FromJson(Map<String, dynamic> json) => Data538(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data538ToJson(Data538 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
