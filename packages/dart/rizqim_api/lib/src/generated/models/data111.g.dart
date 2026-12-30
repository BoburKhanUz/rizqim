// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data111.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data111 _$Data111FromJson(Map<String, dynamic> json) => Data111(
  staff: (json['staff'] as num).toInt(),
  devices: (json['devices'] as num).toInt(),
  zones: (json['zones'] as num).toInt(),
  openOrders: (json['open_orders'] as num).toInt(),
);

Map<String, dynamic> _$Data111ToJson(Data111 instance) => <String, dynamic>{
  'staff': instance.staff,
  'devices': instance.devices,
  'zones': instance.zones,
  'open_orders': instance.openOrders,
};
