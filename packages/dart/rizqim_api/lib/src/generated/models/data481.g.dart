// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data481.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data481 _$Data481FromJson(Map<String, dynamic> json) => Data481(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data481ToJson(Data481 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
