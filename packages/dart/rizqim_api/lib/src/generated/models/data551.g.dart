// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data551.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data551 _$Data551FromJson(Map<String, dynamic> json) => Data551(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data551ToJson(Data551 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
