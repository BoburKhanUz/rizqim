// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data120.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data120 _$Data120FromJson(Map<String, dynamic> json) => Data120(
  staff: (json['staff'] as num).toInt(),
  devices: (json['devices'] as num).toInt(),
  zones: (json['zones'] as num).toInt(),
  openOrders: (json['open_orders'] as num).toInt(),
);

Map<String, dynamic> _$Data120ToJson(Data120 instance) => <String, dynamic>{
  'staff': instance.staff,
  'devices': instance.devices,
  'zones': instance.zones,
  'open_orders': instance.openOrders,
};
