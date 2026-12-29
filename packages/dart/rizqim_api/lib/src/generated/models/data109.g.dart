// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data109.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data109 _$Data109FromJson(Map<String, dynamic> json) => Data109(
  staff: (json['staff'] as num).toInt(),
  devices: (json['devices'] as num).toInt(),
  zones: (json['zones'] as num).toInt(),
  openOrders: (json['open_orders'] as num).toInt(),
);

Map<String, dynamic> _$Data109ToJson(Data109 instance) => <String, dynamic>{
  'staff': instance.staff,
  'devices': instance.devices,
  'zones': instance.zones,
  'open_orders': instance.openOrders,
};
