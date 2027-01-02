// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data186.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data186 _$Data186FromJson(Map<String, dynamic> json) => Data186(
  uuid: json['uuid'] as String,
  name: json['name'] as String?,
  branchId: (json['branch_id'] as num?)?.toInt(),
  smartKassa: json['smart_kassa'] as bool,
  fiscalKassaId: json['fiscal_kassa_id'] as String?,
  kassaStatus: json['kassa_status'] == null
      ? null
      : KassaStatus.fromJson(json['kassa_status'] as Map<String, dynamic>),
  lastSeenAt: json['last_seen_at'] as String?,
);

Map<String, dynamic> _$Data186ToJson(Data186 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'name': instance.name,
  'branch_id': instance.branchId,
  'smart_kassa': instance.smartKassa,
  'fiscal_kassa_id': instance.fiscalKassaId,
  'kassa_status': instance.kassaStatus,
  'last_seen_at': instance.lastSeenAt,
};
