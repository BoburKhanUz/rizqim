// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data505.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data505 _$Data505FromJson(Map<String, dynamic> json) => Data505(
  sendAt: json['send_at'] as String,
  devices: (json['devices'] as num).toInt(),
);

Map<String, dynamic> _$Data505ToJson(Data505 instance) => <String, dynamic>{
  'send_at': instance.sendAt,
  'devices': instance.devices,
};
