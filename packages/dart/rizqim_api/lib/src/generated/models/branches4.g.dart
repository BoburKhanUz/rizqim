// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'branches4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Branches4 _$Branches4FromJson(Map<String, dynamic> json) => Branches4(
  branchId: (json['branch_id'] as num).toInt(),
  name: json['name'] as String,
  bills: (json['bills'] as num).toInt(),
  received: json['received'] as String,
  refunded: json['refunded'] as String,
  net: json['net'] as String,
  openShifts: (json['open_shifts'] as num).toInt(),
  onlineOrders: (json['online_orders'] as num).toInt(),
  onlineRevenue: json['online_revenue'] as String,
);

Map<String, dynamic> _$Branches4ToJson(Branches4 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'name': instance.name,
  'bills': instance.bills,
  'received': instance.received,
  'refunded': instance.refunded,
  'net': instance.net,
  'open_shifts': instance.openShifts,
  'online_orders': instance.onlineOrders,
  'online_revenue': instance.onlineRevenue,
};
