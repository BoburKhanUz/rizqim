// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'by_status2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ByStatus2 _$ByStatus2FromJson(Map<String, dynamic> json) => ByStatus2(
  status: OrderStatus.fromJson(json['status'] as String),
  label: json['label'] as String,
  count: (json['count'] as num).toInt(),
);

Map<String, dynamic> _$ByStatus2ToJson(ByStatus2 instance) => <String, dynamic>{
  'status': instance.status,
  'label': instance.label,
  'count': instance.count,
};
