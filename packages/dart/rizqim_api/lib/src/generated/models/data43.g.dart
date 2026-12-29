// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data43.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data43 _$Data43FromJson(Map<String, dynamic> json) => Data43(
  courier: Courier3.fromJson(json['courier'] as Map<String, dynamic>),
  onShift: json['on_shift'] as bool,
  online: json['online'] as bool,
  needsReassign: json['needs_reassign'] as bool,
  activeDeliveries: (json['active_deliveries'] as num).toInt(),
  lastSeenS: (json['last_seen_s'] as num?)?.toInt(),
  position: json['position'] == null
      ? null
      : Position.fromJson(json['position'] as Map<String, dynamic>),
  mockLocation: json['mock_location'] as bool?,
  overHours: (json['over_hours'] as num?)?.toInt(),
  cashBalance: json['cash_balance'] as String?,
);

Map<String, dynamic> _$Data43ToJson(Data43 instance) => <String, dynamic>{
  'courier': instance.courier,
  'on_shift': instance.onShift,
  'online': instance.online,
  'needs_reassign': instance.needsReassign,
  'active_deliveries': instance.activeDeliveries,
  'last_seen_s': instance.lastSeenS,
  'position': instance.position,
  'mock_location': instance.mockLocation,
  'over_hours': instance.overHours,
  'cash_balance': instance.cashBalance,
};
