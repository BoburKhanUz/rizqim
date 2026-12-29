// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'shifts4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Shifts4 _$Shifts4FromJson(Map<String, dynamic> json) => Shifts4(
  uuid: json['uuid'] as String,
  branchId: (json['branch_id'] as num).toInt(),
  branchName: json['branch_name'] as String?,
  deviceName: json['device_name'] as String?,
  zNumber: (json['z_number'] as num?)?.toInt(),
  status: json['status'] as String,
  openedBy: json['opened_by'] as String?,
  openedAt: json['opened_at'] as String?,
  closedAt: json['closed_at'] as String?,
  bills: (json['bills'] as num).toInt(),
  received: json['received'] as String,
  refunded: json['refunded'] as String,
  net: json['net'] as String,
  openingCheck: json['opening_check'] == null
      ? null
      : OpeningCheck.fromJson(json['opening_check'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Shifts4ToJson(Shifts4 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'branch_id': instance.branchId,
  'branch_name': instance.branchName,
  'device_name': instance.deviceName,
  'z_number': instance.zNumber,
  'status': instance.status,
  'opened_by': instance.openedBy,
  'opened_at': instance.openedAt,
  'closed_at': instance.closedAt,
  'bills': instance.bills,
  'received': instance.received,
  'refunded': instance.refunded,
  'net': instance.net,
  'opening_check': instance.openingCheck,
};
