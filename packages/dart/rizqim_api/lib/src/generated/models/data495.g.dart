// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data495.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data495 _$Data495FromJson(Map<String, dynamic> json) => Data495(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data495ToJson(Data495 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
