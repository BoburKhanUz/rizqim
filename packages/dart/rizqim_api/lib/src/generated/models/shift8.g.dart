// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'shift8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Shift8 _$Shift8FromJson(Map<String, dynamic> json) => Shift8(
  uuid: json['uuid'] as String,
  status: json['status'] as String,
  businessDate: json['business_date'] as String,
  openedAt: json['opened_at'] as String,
  openedBy: (json['opened_by'] as num?)?.toInt(),
  openingCash: json['opening_cash'] as String,
  deviceId: json['device_id'] as String,
);

Map<String, dynamic> _$Shift8ToJson(Shift8 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'status': instance.status,
  'business_date': instance.businessDate,
  'opened_at': instance.openedAt,
  'opened_by': instance.openedBy,
  'opening_cash': instance.openingCash,
  'device_id': instance.deviceId,
};
