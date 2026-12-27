// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data382.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data382 _$Data382FromJson(Map<String, dynamic> json) => Data382(
  branch: Branch19.fromJson(json['branch'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store5.fromJson(json['store'] as Map<String, dynamic>),
  device: Device14.fromJson(json['device'] as Map<String, dynamic>),
  tillUuid: json['till_uuid'] as String?,
  modules: Modules2.fromJson(json['modules'] as Map<String, dynamic>),
  serverTime: json['server_time'] as String,
  cart: json['cart'] == null
      ? null
      : Cart.fromJson(json['cart'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data382ToJson(Data382 instance) => <String, dynamic>{
  'branch': instance.branch,
  'store': instance.store,
  'device': instance.device,
  'till_uuid': instance.tillUuid,
  'modules': instance.modules,
  'server_time': instance.serverTime,
  'cart': instance.cart,
};
