// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data450.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data450 _$Data450FromJson(Map<String, dynamic> json) => Data450(
  branch: Branch20.fromJson(json['branch'] as Map<String, dynamic>),
  store: json['store'] == null
      ? null
      : Store9.fromJson(json['store'] as Map<String, dynamic>),
  device: Device14.fromJson(json['device'] as Map<String, dynamic>),
  tillUuid: json['till_uuid'] as String?,
  modules: Modules2.fromJson(json['modules'] as Map<String, dynamic>),
  serverTime: json['server_time'] as String,
  cart: json['cart'] == null
      ? null
      : Cart.fromJson(json['cart'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data450ToJson(Data450 instance) => <String, dynamic>{
  'branch': instance.branch,
  'store': instance.store,
  'device': instance.device,
  'till_uuid': instance.tillUuid,
  'modules': instance.modules,
  'server_time': instance.serverTime,
  'cart': instance.cart,
};
