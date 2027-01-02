// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data121.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data121 _$Data121FromJson(Map<String, dynamic> json) => Data121(
  staff: (json['staff'] as num).toInt(),
  devices: (json['devices'] as num).toInt(),
  zones: (json['zones'] as num).toInt(),
  openOrders: (json['open_orders'] as num).toInt(),
);

Map<String, dynamic> _$Data121ToJson(Data121 instance) => <String, dynamic>{
  'staff': instance.staff,
  'devices': instance.devices,
  'zones': instance.zones,
  'open_orders': instance.openOrders,
};
