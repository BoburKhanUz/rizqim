// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'by_reason.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ByReason _$ByReasonFromJson(Map<String, dynamic> json) => ByReason(
  reason: json['reason'] as String,
  label: json['label'] as String,
  count: (json['count'] as num).toInt(),
  lostRevenue: json['lost_revenue'] as String,
);

Map<String, dynamic> _$ByReasonToJson(ByReason instance) => <String, dynamic>{
  'reason': instance.reason,
  'label': instance.label,
  'count': instance.count,
  'lost_revenue': instance.lostRevenue,
};
