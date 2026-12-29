// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data110.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data110 _$Data110FromJson(Map<String, dynamic> json) => Data110(
  staff: (json['staff'] as num).toInt(),
  devices: (json['devices'] as num).toInt(),
  zones: (json['zones'] as num).toInt(),
  openOrders: (json['open_orders'] as num).toInt(),
);

Map<String, dynamic> _$Data110ToJson(Data110 instance) => <String, dynamic>{
  'staff': instance.staff,
  'devices': instance.devices,
  'zones': instance.zones,
  'open_orders': instance.openOrders,
};
