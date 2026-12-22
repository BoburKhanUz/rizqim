// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data215.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data215 _$Data215FromJson(Map<String, dynamic> json) => Data215(
  period: Period5.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  summary: Summary5.fromJson(json['summary'] as Map<String, dynamic>),
  byReason: (json['by_reason'] as List<dynamic>)
      .map((e) => ByReason.fromJson(e as Map<String, dynamic>))
      .toList(),
  byActor: (json['by_actor'] as List<dynamic>)
      .map((e) => ByActor.fromJson(e as Map<String, dynamic>))
      .toList(),
  unpaidExpired: UnpaidExpired.fromJson(
    json['unpaid_expired'] as Map<String, dynamic>,
  ),
  refunds: Refunds.fromJson(json['refunds'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data215ToJson(Data215 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'summary': instance.summary,
  'by_reason': instance.byReason,
  'by_actor': instance.byActor,
  'unpaid_expired': instance.unpaidExpired,
  'refunds': instance.refunds,
};
