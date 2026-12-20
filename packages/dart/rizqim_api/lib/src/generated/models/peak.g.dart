// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'peak.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Peak _$PeakFromJson(Map<String, dynamic> json) => Peak(
  hour: (json['hour'] as num).toInt(),
  revenue: json['revenue'] as String,
  payments: (json['payments'] as num).toInt(),
);

Map<String, dynamic> _$PeakToJson(Peak instance) => <String, dynamic>{
  'hour': instance.hour,
  'revenue': instance.revenue,
  'payments': instance.payments,
};
