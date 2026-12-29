// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data520.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data520 _$Data520FromJson(Map<String, dynamic> json) => Data520(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data520ToJson(Data520 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
