// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data523.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data523 _$Data523FromJson(Map<String, dynamic> json) => Data523(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data523ToJson(Data523 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
