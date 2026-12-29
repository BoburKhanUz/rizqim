// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data504.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data504 _$Data504FromJson(Map<String, dynamic> json) => Data504(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data504ToJson(Data504 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
