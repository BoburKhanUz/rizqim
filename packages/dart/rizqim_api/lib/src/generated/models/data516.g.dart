// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data516.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data516 _$Data516FromJson(Map<String, dynamic> json) => Data516(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data516ToJson(Data516 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
